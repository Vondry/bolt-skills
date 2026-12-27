<?php

declare(strict_types=1);

namespace App\Controller;

use Bolt\Controller\Frontend\FrontendZoneInterface;
use Bolt\Controller\TwigAwareController;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mailer\Exception\LogicException as NotSent;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * „Odstoupit od smlouvy“ (bolt-legal-cz EC-05, § 1830a OZ, mandatory from 1 January 2027).
 *
 * The footer link is the first control. This page is the second step: the consumer gives a name, the
 * contract and an e-mail address, and presses „Potvrdit odstoupení od smlouvy“. The statement goes to
 * the operator, then its text with the date and time of sending to the consumer.
 *
 *  - The page never claims more than happened. A withdrawal counts as sent once the mail server has
 *    taken the operator's copy; when it has not, the page says so and shows the other ways to withdraw.
 *  - It asks for nothing the law does not list. No reason, no account, no order lookup that could refuse.
 *  - No session, so no cookie and no CSRF token: the visitor is anonymous, and a forged request could do
 *    nothing its author cannot do by sending the form.
 *  - Nothing is stored in the database. The operator's mailbox is the record.
 *
 * Copied by scaffold.sh --online-contracts; shared by every project — change the skill, not the copy.
 */
final class WithdrawalController extends TwigAwareController implements FrontendZoneInterface
{
    /**
     * Field => longest accepted value. The e-mail limit is the one of RFC 5321.
     */
    private const FIELDS = [
        'name' => 200,
        'contract' => 2000,
        'email' => 254,
    ];

    /**
     * The law counts days in the operator's time zone, whatever the server is set to.
     */
    private const TIMEZONE = 'Europe/Prague';

    /**
     * @param \Closure(): TransportInterface $transport the transport itself, not the mailer: a mailer with
     *                                                  a message queue reports success before anything is sent
     */
    public function __construct(
        #[AutowireServiceClosure('mailer.transports')]
        private readonly \Closure $transport,
        #[Autowire(service: 'limiter.legal_withdrawal')]
        private readonly RateLimiterFactory $limiter,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        #[Autowire('%legal_withdrawal.to%')]
        private readonly ?string $recipient = null,
        #[Autowire('%legal_withdrawal.from%')]
        private readonly ?string $sender = null,
        #[Autowire(env: 'default::MAILER_DSN')]
        private readonly ?string $mailerDsn = null,
    ) {
    }

    #[Route('/odstoupeni-od-smlouvy', name: 'withdrawal', methods: ['GET', 'POST'], priority: 10)]
    #[Route('/{_locale}/odstoupeni-od-smlouvy', name: 'withdrawal_locale', requirements: [
        '_locale' => '%app_locales%',
    ], methods: ['GET', 'POST'], priority: 10)]
    public function __invoke(Request $request): Response
    {
        if (! $request->isMethod('POST')) {
            return $this->page('form', []);
        }

        $values = $this->values($request);
        $errors = $this->errors($values);
        if ($errors === [] && $request->request->getString('extra') !== '') {
            // The field people do not see. Autofill fills it too, so say so instead of faking a success:
            // the form comes back with the field empty and the next attempt goes through.
            $errors['form'] = 'legal.withdrawal_form.error_retry';
        }
        if ($errors !== []) {
            return $this->page('form', $values, Response::HTTP_UNPROCESSABLE_ENTITY, $errors);
        }

        // Per visitor, and per address the confirmation goes to: the form must not send mail in bulk.
        foreach (['ip ' . $request->getClientIp(), 'mail ' . mb_strtolower($values['email'])] as $key) {
            if (! $this->limiter->create(hash('sha256', $key))->consume()->isAccepted()) {
                return $this->page('failed', $values, Response::HTTP_TOO_MANY_REQUESTS);
            }
        }

        return $this->withdraw($values, $request->getLocale());
    }

    /**
     * @param array{name: string, contract: string, email: string} $values
     */
    private function withdraw(array $values, string $locale): Response
    {
        $operator = $this->operator();
        $now = new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));
        $reference = 'OD-' . $now->format('Ymd-His') . '-' . mb_strtoupper(bin2hex(random_bytes(2)));
        // Both e-mails list these, each under its label legal.withdrawal_form.<key>.
        $facts = [
            'operator' => $operator['identity'],
            ...$values,
            'sent_at' => $now->format('j. n. Y H:i:s') . ' (' . self::TIMEZONE . ')',
            'reference' => $reference,
        ];

        try {
            $consumer = new Address($values['email'], $values['name']);
            $this->send($operator['email'], $consumer, 'operator', $facts, $this->defaultLocale);
        } catch (MailerException|MimeException $exception) {
            $this->logger->critical('Withdrawal form: the statement was not delivered to the operator.', [
                'exception' => $exception,
            ]);

            return $this->page('failed', $values, Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $confirmed = true;
        try {
            $this->send($consumer, null, 'consumer', $facts, $locale);
        } catch (MailerException|MimeException $exception) {
            // The withdrawal itself has arrived. The operator has to confirm this one by hand.
            $confirmed = false;
            $this->logger->critical("Withdrawal form: {$reference} has no e-mail confirmation, send it by hand.", [
                'exception' => $exception,
            ]);
        }

        return $this->page('sent', $values, Response::HTTP_OK, [], [
            'reference' => $reference,
            'sent_at' => $facts['sent_at'],
            'confirmed' => $confirmed,
        ]);
    }

    /**
     * @param array<string, string> $facts
     */
    private function send(string|Address $to, ?Address $replyTo, string $kind, array $facts, string $locale): void
    {
        if (trim((string) $this->mailerDsn) === '' || str_contains((string) $this->mailerDsn, 'null://')) {
            // null:// accepts every message and delivers none: a confirmation would be a lie.
            throw new NotSent('MAILER_DSN sends no mail.');
        }

        $trans = fn (string $key, array $parameters = []): string => $this->translator->trans("legal.withdrawal_form.{$key}", $parameters, null, $locale);
        $lines = [];
        foreach ($facts as $key => $value) {
            $lines[] = $trans($key) . ': ' . $value;
        }

        $operator = $this->operator();
        $email = (new Email())
            ->from(new Address($this->sender ?? $operator['email'], $operator['name']))
            ->to($to)
            ->subject($trans("mail_{$kind}_subject", ['%reference%' => $facts['reference']]))
            // Plain text only: what the visitor typed cannot become markup in anybody's mail client.
            ->text(implode("\n\n", [$trans("mail_{$kind}_intro"), $trans('statement'), implode("\n", $lines), $trans("mail_{$kind}_note")]) . "\n");
        if ($replyTo !== null) {
            $email->replyTo($replyTo);
        }

        if (($this->transport)()->send($email) === null) {
            throw new NotSent('The message was rejected before sending.');
        }
    }

    /**
     * @return array{name: string, contract: string, email: string}
     */
    private function values(Request $request): array
    {
        $line = static fn (string $value): string => trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value));
        $text = static fn (string $value): string => trim((string) preg_replace('/[^\P{Cc}\n]+/u', '', str_replace(["\r\n", "\r"], "\n", $value)));

        return [
            'name' => $line($request->request->getString('name')),
            'contract' => $text($request->request->getString('contract')),
            'email' => $line($request->request->getString('email')),
        ];
    }

    /**
     * @param array{name: string, contract: string, email: string} $values
     *
     * @return array<string, string> field => translation key
     */
    private function errors(array $values): array
    {
        $errors = [];
        foreach (self::FIELDS as $field => $limit) {
            if ($values[$field] === '') {
                $errors[$field] = "legal.withdrawal_form.error_{$field}";
            } elseif (mb_strlen($values[$field]) > $limit) {
                $errors[$field] = 'legal.withdrawal_form.error_too_long';
            }
        }
        if (! isset($errors['email'])) {
            try {
                new Address($values['email']);
            } catch (MimeException) {
                $errors['email'] = 'legal.withdrawal_form.error_email';
            }
        }

        return $errors;
    }

    /**
     * Who gets the statement, from theme.yaml `contact:` (the identity in the footer).
     *
     * @return array{name: string, email: string, identity: string}
     */
    private function operator(): array
    {
        $contact = fn (string $key): string => is_scalar($value = $this->config->get("theme/contact/{$key}")) ? trim((string) $value) : '';
        $ico = $contact('ico');

        return [
            'name' => $contact('name'),
            'email' => $this->recipient ?? $contact('email'),
            'identity' => implode(', ', array_filter([$contact('name'), $contact('address'), $ico === '' ? '' : "IČO {$ico}"])),
        ];
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string|bool> $receipt
     */
    private function page(string $state, array $values, int $status = Response::HTTP_OK, array $errors = [], array $receipt = []): Response
    {
        $response = $this->render('static-pages/withdrawal.twig', [
            'state' => $state,
            'values' => $values,
            'errors' => $errors,
            'limits' => self::FIELDS,
            'receipt' => $receipt,
        ], new Response('', $status));
        // Personal data on the page: no browser, proxy or CDN keeps a copy.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
