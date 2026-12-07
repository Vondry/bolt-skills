<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Kernel;
use Bolt\Entity\User;
use Bolt\Form\ChangePasswordFormType;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Every class in src/ is found and checked in the booted kernel, so this file is the same in
 * every project: a Twig extension must be registered and own each of its function and filter
 * names (a Bolt or bundle extension with the same name would win silently), a form type extension
 * must apply to the types it extends, and a subscriber must listen with the priorities it asks for.
 * A new kind of class fails here until it gets a check.
 */
#[CoversNothing]
final class ServiceWiringTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function appClasses(): iterable
    {
        $files = glob(dirname(__DIR__, 2) . '/src/*.php') ?: [];
        foreach ($files as $file) {
            $class = 'App\\' . basename($file, '.php');
            if ($class !== Kernel::class && class_exists($class)) {
                yield $class => [$class];
            }
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('appClasses')]
    public function testIsWiredIntoTheApplication(string $class): void
    {
        self::bootKernel();

        match (true) {
            is_subclass_of($class, AbstractExtension::class) => $this->assertTwigExtension($class),
            is_subclass_of($class, AbstractTypeExtension::class) => $this->assertFormTypeExtension($class),
            is_subclass_of($class, EventSubscriberInterface::class) => $this->assertEventSubscriber($class),
            default => self::fail("{$class} is not a Twig extension, form type extension or event subscriber: add a wiring check for it."),
        };
    }

    /**
     * bolt-security-hardening sets the admin's minimum length in config/validator/user.yaml and
     * bolt-auth-screens the reset form's in bolt_auth.password_min_length: they must agree.
     */
    public function testTheResetFormRequiresTheSamePasswordLengthAsTheAdmin(): void
    {
        self::bootKernel();
        $minLength = self::getContainer()->getParameter('bolt_auth.password_min_length');

        $validator = self::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);
        $metadata = $validator->getMetadataFor(User::class);
        self::assertInstanceOf(ClassMetadata::class, $metadata);
        $adminMinimums = [];
        foreach ($metadata->getPropertyMetadata('plainPassword') as $property) {
            foreach ($property->getConstraints() as $constraint) {
                if ($constraint instanceof Length && $constraint->min !== null) {
                    $adminMinimums[] = $constraint->min;
                }
            }
        }
        self::assertNotSame([], $adminMinimums, 'The admin has a Length rule on User::plainPassword.');
        self::assertSame($minLength, max($adminMinimums));

        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);
        $first = $factory->create(ChangePasswordFormType::class)->get('plainPassword')->getConfig()->getOption('first_options');
        self::assertIsArray($first);
        self::assertIsArray($first['attr']);
        self::assertSame($minLength, $first['attr']['minlength']);
    }

    /**
     * @param class-string<AbstractExtension> $class
     */
    private function assertTwigExtension(string $class): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertTrue($twig->hasExtension($class), "{$class} is registered in Twig.");
        $extension = $twig->getExtension($class);

        $callables = [
            ...array_map(static fn (TwigFunction $function): array => ['function', $function, $twig->getFunction($function->getName())], $extension->getFunctions()),
            ...array_map(static fn (TwigFilter $filter): array => ['filter', $filter, $twig->getFilter($filter->getName())], $extension->getFilters()),
        ];
        self::assertNotSame([], $callables, "{$class} provides a Twig function or filter.");

        foreach ($callables as [$kind, $own, $resolved]) {
            self::assertNotNull($resolved, "The {$kind} {$own->getName()}() resolves.");
            self::assertSame(
                $own->getCallable(),
                $resolved->getCallable(),
                "The {$kind} {$own->getName()}() of {$class} is not shadowed by another extension.",
            );
        }

        // Of two functions or filters with one name only one runs, so neither may shadow the other.
        $ownNames = array_map(static fn (array $callable): string => $callable[0] . ' ' . $callable[1]->getName(), $callables);
        foreach ($twig->getExtensions() as $other) {
            if ($other === $extension) {
                continue;
            }
            $otherNames = [
                ...array_map(static fn (TwigFunction $function): string => 'function ' . $function->getName(), $other->getFunctions()),
                ...array_map(static fn (TwigFilter $filter): string => 'filter ' . $filter->getName(), $other->getFilters()),
            ];
            self::assertSame([], array_values(array_intersect($ownNames, $otherNames)), "{$class} and " . $other::class . ' share no name.');
        }
    }

    /**
     * @param class-string<AbstractTypeExtension> $class
     */
    private function assertFormTypeExtension(string $class): void
    {
        $registry = self::getContainer()->get('form.registry');
        self::assertInstanceOf(FormRegistryInterface::class, $registry);

        foreach ($class::getExtendedTypes() as $type) {
            $extensions = array_map(get_class(...), $registry->getType($type)->getTypeExtensions());
            self::assertContains($class, $extensions, "{$class} applies to {$type}.");
        }
    }

    /**
     * @param class-string<EventSubscriberInterface> $class
     */
    private function assertEventSubscriber(string $class): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        foreach ($class::getSubscribedEvents() as $event => $params) {
            foreach (self::listenerDefinitions($params) as [$method, $priority]) {
                $found = null;
                foreach ($dispatcher->getListeners($event) as $listener) {
                    if (is_array($listener) && $listener[0] instanceof $class && $listener[1] === $method) {
                        $found = $listener;
                    }
                }
                self::assertIsCallable($found, "{$class}::{$method}() listens to {$event}.");
                self::assertSame($priority, $dispatcher->getListenerPriority($event, $found), "{$class}::{$method}() has priority {$priority} on {$event}.");
            }
        }
    }

    /**
     * The three forms of EventSubscriberInterface::getSubscribedEvents() values, as [method, priority] pairs.
     *
     * @param string|array{0: string, 1?: int}|list<array{0: string, 1?: int}> $params
     * @return list<array{string, int}>
     */
    private static function listenerDefinitions(string|array $params): array
    {
        if (is_string($params)) {
            return [[$params, 0]];
        }
        if (is_string($params[0])) {
            /** @var array{0: string, 1?: int} $params */
            return [[$params[0], $params[1] ?? 0]];
        }

        /** @var list<array{0: string, 1?: int}> $params */
        return array_map(static fn (array $listener): array => [$listener[0], $listener[1] ?? 0], $params);
    }
}
