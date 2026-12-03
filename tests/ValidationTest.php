<?php
declare(strict_types=1);

namespace Fynix\Tests;

use Fynix\Contracts\ValidationListener;
use Fynix\Exceptions\UndeclaredPropertyException;
use Fynix\Exceptions\UnknownClassException;
use Fynix\Rule;
use Fynix\RuleSet;
use Fynix\Rules;
use Fynix\Rules\AllOf;
use Fynix\Rules\AnyOf;
use Fynix\Rules\Not;
use Fynix\ValidationHandler;
use Fynix\ValidationRegistry;
use Fynix\Validators\EmailValidator;
use Fynix\Validators\ImageValidator;
use Fynix\Validators\ImagesValidator;
use Fynix\Validators\NumberValidator;
use Fynix\Validators\ObjectArrayValidator;
use Fynix\Validators\ObjectValidator;
use Fynix\Validators\PasswordValidator;
use Fynix\Validators\PhoneNumberValidator;
use Fynix\Validators\StringValidator;
use Fynix\Validators\UsernameValidator;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ValidationTest extends TestCase
{
    protected function setUp(): void
    {
        ValidationRegistry::clear();
        ValidationHandler::clearListeners();
    }

    protected function tearDown(): void
    {
        ValidationHandler::clearListeners();
    }

    public function testRuleBuildsEveryConcreteValidatorWithDerivedLabels(): void
    {
        $cases = [
            'string' => ['firstName', 'First Name', StringValidator::class],
            'number' => ['age', 'Age', NumberValidator::class],
            'email' => ['email', 'Email', EmailValidator::class],
            'phoneNumber' => ['phoneNumber', 'Phone Number', PhoneNumberValidator::class],
            'password' => ['password', 'Password', PasswordValidator::class],
            'image' => ['profileImage', 'Profile Image', ImageValidator::class],
            'images' => ['galleryImages', 'Gallery Images', ImagesValidator::class],
            'object' => ['address', 'Address', ObjectValidator::class],
            'objectArray' => ['items', 'Items', ObjectArrayValidator::class],
            'username' => ['userName', 'User Name', UsernameValidator::class],
        ];

        foreach ($cases as $method => [$field, $label, $className]) {
            $validator = in_array($method, ['object', 'objectArray'], true)
                ? Rule::$method($field, Address::class)
                : Rule::$method($field);

            self::assertInstanceOf($className, $validator);
            self::assertSame($label, $validator->name());
        }
    }

    public function testAdditionalValidatorsAreAvailableAndValidateValues(): void
    {
        self::assertNull(Rule::boolean('enabled')->validate(true));
        self::assertNotNull(Rule::boolean('enabled')->validate('true'));
        self::assertNull(Rule::dateTime('createdAt')->validate('2026-09-11'));
        self::assertNull(Rule::date('birthDate')->validate('2026-09-11'));
        self::assertNotNull(Rule::date('birthDate')->validate('2026-09-11 14:30'));
        self::assertNull(Rule::time('startTime')->validate('14:30'));
        self::assertNull(Rule::time('startTime')->validate('14:30:45'));
        self::assertNotNull(Rule::time('startTime')->validate('2026-09-11'));
        self::assertNull(Rule::date('birthDate')->min('2020-01-01')->max('2026-12-31')->validate('2026-09-11'));
        self::assertSame('date.min', Rule::date('birthDate')->min('2020-01-01')->validate('2019-12-31')?->code);
        self::assertSame('date.max', Rule::date('birthDate')->max('2026-12-31')->validate('2027-01-01')?->code);
        self::assertNull(Rule::time('startTime')->min('09:00')->max('17:00')->validate('12:30'));
        self::assertSame('time.min', Rule::time('startTime')->min('09:00')->validate('08:30')?->code);
        self::assertSame('time.max', Rule::time('startTime')->max('17:00')->validate('17:30')?->code);
        self::assertSame('datetime.min', Rule::dateTime('createdAt')->min('2026-01-01')->validate('2025-12-31')?->code);
        self::assertSame('datetime.max', Rule::dateTime('createdAt')->max('2026-12-31')->validate('2027-01-01')?->code);
        self::assertNull(Rule::arrayOf('tags')->min(1)->validate(['php']));
        self::assertCount(
            1,
            Rule::arrayOf('tags')->each(Rule::string('tag'))->validateAll(['php', ''])
        );
        self::assertNull(Rule::url('website')->validate('https://example.com'));
        self::assertNull(Rule::uuid('id')->validate('550e8400-e29b-41d4-a716-446655440000'));
        self::assertNull(Rule::integer('count')->min(1)->validate(2));
        self::assertNull(Rule::decimal('price')->max(10.5)->validate(9.5));
        self::assertNull(Rule::number('score')->between(1, 10)->validate(1));
        self::assertNull(Rule::number('score')->between(1, 10)->validate(10));
        self::assertSame('Score must be at least 1.', Rule::number('score')->between(1, 10)->validate(0)?->message);
        self::assertNull(Rule::integer('count')->between(1, 10)->validate(5));
        self::assertSame('integer.max', Rule::integer('count')->between(1, 10)->validate(11)?->code);
        self::assertNull(Rule::decimal('price')->between(1, 10.5)->validate(9.5));
        self::assertSame('decimal.min', Rule::decimal('price')->between(1, 10.5)->validate(0.5)?->code);
        self::assertNull(Rule::enum('state', Status::class)->validate(Status::Active));
        self::assertNull(Rule::enum('state', Status::class)->validate('active'));
        self::assertNull(Rule::ipAddress('ip')->validate('127.0.0.1'));
        self::assertNull(Rule::regex('code', '/^[A-Z]+$/')->validate('ABC'));
    }

    public function testValidatorsReturnStructuredErrorsForInvalidValues(): void
    {
        self::assertSame('boolean.invalid', Rule::boolean('enabled')->validate('false')?->code);
        self::assertSame('datetime.invalid', Rule::dateTime('createdAt')->validate('not-a-date')?->code);
        self::assertSame('date.invalid', Rule::date('birthDate')->validate('09/11/2026')?->code);
        self::assertSame('time.invalid', Rule::time('startTime')->validate('not-a-time')?->code);
        self::assertSame('url.invalid', Rule::url('website')->validate('not a url')?->code);
        self::assertSame('uuid.invalid', Rule::uuid('id')->validate('invalid')?->code);
        self::assertSame('integer.invalid', Rule::integer('count')->validate(1.5)?->code);
        self::assertSame('decimal.invalid', Rule::decimal('price')->validate(1)?->code);
        self::assertSame('ip.invalid', Rule::ipAddress('ip')->validate('999.999.999.999')?->code);
        self::assertSame('regex.invalid', Rule::regex('code', '/^[A-Z]+$/')->validate('abc')?->code);
        self::assertSame('enum.invalid', Rule::enum('state', Status::class)->validate('unknown')?->code);
        self::assertSame('email.invalid', Rule::email('email')->validate('invalid')?->code);
        self::assertSame('phone.invalid', Rule::phoneNumber('phone')->validate('123456789a')?->code);
        self::assertSame('username.characters', Rule::username('username')->validate('bad-name')?->code);
    }

    public function testArrayRulesHandleWrongShapesAndInvalidItems(): void
    {
        self::assertSame('array.invalid', Rule::arrayOf('tags')->validate('not-an-array')?->code);
        self::assertSame('array.min', Rule::arrayOf('tags')->min(2)->validate([])?->code);
        self::assertSame('array.max', Rule::arrayOf('tags')->max(1)->validate(['a', 'b'])?->code);

        $errors = Rule::arrayOf('tags')->each(Rule::string('item'))->validateAll(['valid', 123]);

        self::assertCount(1, $errors);
        self::assertSame('tags.1', $errors[0]->field_name);
    }

    public function testImageValidatorsRejectMalformedUploadShapes(): void
    {
        self::assertSame('required', Rule::image('image')->validate([])?->code);
        self::assertSame('images.invalid', Rule::images('images')->validate('not-an-array')?->code);
        self::assertNull(Rule::images('images')->optional()->validate(null));
    }

    public function testLabelDerivationSupportsSnakeCaseAcronymsAndEmptyOverride(): void
    {
        self::assertSame('First Name', Rule::string('first_name')->name());
        self::assertSame('Api URL', Rule::string('apiURL')->name());
        self::assertSame('', Rule::string('firstName')->label('')->name());
    }

    public function testScopedRuleChecksOwnerProperties(): void
    {
        $validator = Rule::on(User::class)->string('firstName');

        self::assertSame('firstName', $validator->propertyName());
        self::assertSame('First Name', $validator->name());
    }

    public function testObjectBoundRulesValidateWithoutPassingTheFieldValue(): void
    {
        $user = new User();
        $user->name = 'A';

        $error = Rule::for($user)->string('name')->min(2)->max(30)->validate();

        self::assertNotNull($error);
        self::assertSame('length.min', $error->code);

        $user->name = 'Bishal';
        self::assertNull(Rule::for($user)->string('name')->min(2)->max(30)->validate());
    }

    public function testObjectBoundNestedRulesFailLoudlyInsteadOfReturningFalseSuccess(): void
    {
        $order = new Order();
        $order->address = new Address();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Nested validators must run through ValidationHandler::validate().');

        Rule::for($order)->object('address', Address::class)->validate();
    }

    public function testObjectBoundObjectArrayRulesFailLoudlyInsteadOfReturningFalseSuccess(): void
    {
        $order = new Order();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Nested validators must run through ValidationHandler::validate().');

        Rule::for($order)->objectArray('items', Item::class)->validate();
    }

    public function testHandlerCanValidateExplicitRulesWithoutUsingTheRegistry(): void
    {
        $user = new User();
        $rules = [
            Rule::on(User::class)->string('firstName')->min(2),
        ];

        $errors = ValidationHandler::validate($user, rules: $rules);

        self::assertSame('First Name is required.', $errors['firstName']);
    }

    public function testUnboundZeroArgumentValidateFailsLoudlyInsteadOfSilentSuccess(): void
    {
        $error = Rule::string('firstName')->min(2)->validate();

        self::assertNotNull($error);
        self::assertSame('required', $error->code);
    }

    public function testScopedRuleThrowsTypedDefinitionExceptions(): void
    {
        try {
            Rule::on('NotARealClass');
            self::fail('Expected an unknown class exception.');
        } catch (UnknownClassException $exception) {
            self::assertSame('Class or interface NotARealClass does not exist.', $exception->getMessage());
        }

        try {
            Rule::on(User::class)->string('doesNotExist');
            self::fail('Expected an undeclared property exception.');
        } catch (UndeclaredPropertyException $exception) {
            self::assertSame(User::class . ' does not contain property doesNotExist.', $exception->getMessage());
        }
    }

    public function testScopedObjectRulesCheckBothPropertyAndTargetClass(): void
    {
        self::expectException(UndeclaredPropertyException::class);
        Rule::on(User::class)->object('doesNotExist', Address::class);
    }

    public function testBareObjectRulesCheckOnlyTargetClass(): void
    {
        self::expectException(UnknownClassException::class);
        Rule::object('address', 'NotARealClass');
    }

    public function testRuleSetDelegatesAndRejectsUnknownMethods(): void
    {
        $ruleSet = new RuleSet(User::class);
        self::assertInstanceOf(StringValidator::class, $ruleSet->string('firstName'));

        self::expectException(\BadMethodCallException::class);
        /** @phpstan-ignore-next-line */
        $ruleSet->missing('firstName');
    }

    public function testCompletenessMapsEveryConcreteValidatorToRuleAndRuleSet(): void
    {
        foreach (glob(__DIR__ . '/../src/Validators/*Validator.php') ?: [] as $file) {
            /** @phpstan-ignore argument.type */
            $reflection = new ReflectionClass('Fynix\\Validators\\' . basename($file, '.php'));
            if ($reflection->isAbstract() || $reflection->isInterface()) {
                continue;
            }

            $method = lcfirst(substr($reflection->getShortName(), 0, -strlen('Validator')));
            self::assertTrue(method_exists(Rule::class, $method));
            self::assertTrue(method_exists(RuleSet::class, $method));
        }
    }

    public function testConcreteValidatorConstructorsAreNotPublic(): void
    {
        foreach (glob(__DIR__ . '/../src/Validators/*Validator.php') ?: [] as $file) {
            /** @phpstan-ignore argument.type */
            $reflection = new ReflectionClass('Fynix\\Validators\\' . basename($file, '.php'));
            if ($reflection->isAbstract() || $reflection->isInterface()) {
                continue;
            }

            self::assertNotNull($reflection->getConstructor());
            self::assertFalse($reflection->getConstructor()->isPublic());
            self::assertTrue($reflection->hasMethod('__makeInternal'));
        }
    }

    public function testFluentMethodsReturnNewInstances(): void
    {
        $cases = [
            [Rule::string('name'), 'min', [3]],
            [Rule::string('name'), 'max', [10]],
            [Rule::string('name'), 'length', [2, 10]],
            [Rule::string('name'), 'optional', []],
            [Rule::number('age'), 'min', [18]],
            [Rule::number('age'), 'max', [99]],
            [Rule::email('email'), 'verifyDomain', [false]],
            [Rule::image('image'), 'maxFileSizeMB', [2]],
            [Rule::images('images'), 'min', [1]],
            [Rule::images('images'), 'max', [2]],
            [Rule::objectArray('items', Item::class), 'min', [1]],
            [Rule::objectArray('items', Item::class), 'max', [2]],
            [Rule::username('username'), 'uniqueUsing', [static fn(string $value): bool => false]],
        ];

        foreach ($cases as [$validator, $method, $arguments]) {
            self::assertNotSame($validator, $validator->{$method}(...$arguments));
        }
    }

    public function testExistingValidationBehaviorRemainsAvailableThroughRule(): void
    {
        $validator = Rule::string('name')->min(3)->max(10)->optional();

        self::assertSame(3, $validator->minLength());
        self::assertSame(10, $validator->maxLength());
        self::assertFalse($validator->requiredState());
        self::assertTrue(Rule::string('name')->required()->requiredState());
        self::assertNull($validator->validate(null));
        self::assertNotNull($validator->validate('ab'));
        self::assertNull($validator->validate('Bishal'));
        self::assertSame('length.min', Rule::string('name')->min(2)->validate('A')?->code);
    }

    public function testGenericValueSetRulesUseStrictComparison(): void
    {
        self::assertNull(Rule::string('role')->in(['admin', 'editor'])->validate('admin'));
        self::assertNotNull(Rule::string('role')->in(['admin', 'editor'])->validate('owner'));
        self::assertNull(Rule::number('age')->notIn([0, 1])->validate(18));
        self::assertNotNull(Rule::number('age')->notIn([18])->validate(18));
        self::assertNotNull(Rule::number('age')->in(['18'])->validate(18));
    }

    public function testCrossFieldAndConditionalRulesUseTheOwningObject(): void
    {
        ValidationRegistry::register(Registration::class, static fn(RuleSet $rules): array => [
            $rules->string('passwordConfirmation')->sameAs('password'),
            $rules->string('username')->differentFrom('password'),
            $rules->string('companyName')->optional()->requiredIf('accountType', 'business'),
            $rules->string('individualId')->optional()->requiredUnless('accountType', 'individual'),
            $rules->string('nickname')->optional()->prohibitedIf('accountType', 'business'),
            $rules->string('businessName')->optional()->prohibitedUnless('accountType', 'individual'),
        ]);

        $registration = new Registration();
        $registration->password = 'secret';
        $registration->passwordConfirmation = 'mismatch';
        $registration->username = 'secret';
        $registration->accountType = 'business';
        $registration->nickname = 'not allowed';
        $registration->businessName = 'Acme';

        $errors = ValidationHandler::validateAndFlatten($registration);

        self::assertArrayHasKey('passwordConfirmation', $errors);
        self::assertArrayHasKey('username', $errors);
        self::assertArrayHasKey('companyName', $errors);
        self::assertArrayHasKey('individualId', $errors);
        self::assertArrayHasKey('nickname', $errors);
        self::assertArrayHasKey('businessName', $errors);
    }

    public function testConditionalRulesAcceptClosurePredicates(): void
    {
        ValidationRegistry::register(Registration::class, static fn(RuleSet $rules): array => [
            $rules->string('companyName')->optional()->requiredIf(
                static fn(Registration $registration): bool => $registration->accountType === 'business'
            ),
            $rules->string('individualId')->optional()->requiredUnless(
                static fn(Registration $registration): bool => $registration->accountType === 'individual'
            ),
            $rules->string('nickname')->optional()->prohibitedIf(
                static fn(Registration $registration): bool => $registration->accountType === 'business'
            ),
            $rules->string('businessName')->optional()->prohibitedUnless(
                static fn(Registration $registration): bool => $registration->accountType === 'individual'
            ),
        ]);

        $registration = new Registration();
        $registration->accountType = 'business';
        $registration->nickname = 'not allowed';
        $registration->businessName = 'Acme';

        $errors = ValidationHandler::validateAndFlatten($registration);

        self::assertArrayHasKey('companyName', $errors);
        self::assertArrayHasKey('individualId', $errors);
        self::assertArrayHasKey('nickname', $errors);
        self::assertArrayHasKey('businessName', $errors);
    }

    public function testRelatedRulesAcceptClosureValueResolvers(): void
    {
        ValidationRegistry::register(Registration::class, static fn(RuleSet $rules): array => [
            $rules->string('passwordConfirmation')->sameAs(
                static fn(Registration $registration): string => $registration->password
            ),
            $rules->string('username')->differentFrom(
                static fn(Registration $registration): string => $registration->password
            ),
        ]);

        $registration = new Registration();
        $registration->password = 'secret';
        $registration->passwordConfirmation = 'mismatch';
        $registration->username = 'secret';

        $errors = ValidationHandler::validateAndFlatten($registration);

        self::assertArrayHasKey('passwordConfirmation', $errors);
        self::assertArrayHasKey('username', $errors);
    }

    public function testWhenConditionGatesAnyValidator(): void
    {
        ValidationRegistry::register(Registration::class, static fn(RuleSet $rules): array => [
            $rules->string('companyName')
                ->min(10)
                ->when(static fn(object $registration): bool =>
                    $registration instanceof Registration && $registration->accountType === 'business'
                ),
        ]);

        $registration = new Registration();
        $registration->accountType = 'individual';

        self::assertSame([], ValidationHandler::validate($registration));

        $registration->accountType = 'business';
        $registration->companyName = 'Acme';

        self::assertSame('Company Name is too short. This field must be at least 10 characters.', ValidationHandler::validateAndFlatten($registration)['companyName']);
    }

    public function testLegacyRuleBuilderUsesV3Validators(): void
    {
        $resolver = Rules::for(User::class)
            ->string('firstName')
            ->min(2)
            ->when(static fn(object $user): bool => $user instanceof User)
            ->rules();

        ValidationRegistry::register(User::class, static fn(RuleSet $rules): array => $resolver);

        $user = new User();
        $user->firstName = 'A';

        self::assertSame('First Name is too short. This field must be at least 2 characters.', ValidationHandler::validateAndFlatten($user)['firstName']);
    }

    public function testRegisteredValidationReadsPrivateProperties(): void
    {
        ValidationRegistry::register(PrivateUser::class, static fn(RuleSet $rules): array => [
            $rules->string('name')->min(2),
        ]);

        $user = new PrivateUser('A');

        self::assertSame('Name is too short. This field must be at least 2 characters.', ValidationHandler::validateAndFlatten($user)['name']);
    }

    public function testCombinatorsShortCircuitAndInvert(): void
    {
        $all = new AllOf([Rule::string('name')->min(3), Rule::string('name')->max(10)]);
        self::assertNotNull($all->validate('x'));
        self::assertNull($all->validate('valid'));

        $any = new AnyOf([Rule::string('name')->min(10), Rule::string('name')->max(10)]);
        self::assertNull($any->validate('valid'));
        self::assertNotNull($any->validate('x'));

        $not = new Not(Rule::string('name')->min(3), 'Name must not be a long string.');
        self::assertNull($not->validate('x'));
        self::assertSame('Name must not be a long string.', $not->validate('valid')?->message);
    }

    public function testNestedObjectsAndArraysUseRuleSetRecursively(): void
    {
        ValidationRegistry::register(Address::class, static fn(RuleSet $rules): array => [
            $rules->string('street'),
        ]);
        ValidationRegistry::register(Item::class, static fn(RuleSet $rules): array => [
            $rules->string('name'),
        ]);
        ValidationRegistry::register(Order::class, static fn(RuleSet $rules): array => [
            $rules->object('address', Address::class),
            $rules->objectArray('items', Item::class),
        ]);

        $order = new Order();
        $order->address = new Address();
        $order->items = [new Item()];

        $errors = ValidationHandler::validateAndFlatten($order);
        self::assertArrayHasKey('address.street', $errors);
        self::assertArrayHasKey('items.0.name', $errors);
    }

    public function testNestedValidationReportsWrongObjectTypesAndArrayItems(): void
    {
        ValidationRegistry::register(Address::class, static fn(RuleSet $rules): array => [
            $rules->string('street'),
        ]);
        ValidationRegistry::register(Item::class, static fn(RuleSet $rules): array => [
            $rules->string('name'),
        ]);
        ValidationRegistry::register(MalformedOrder::class, static fn(RuleSet $rules): array => [
            $rules->object('address', Address::class),
            $rules->objectArray('items', Item::class),
        ]);

        $order = new MalformedOrder();
        $order->address = new \stdClass();
        $order->items = [new Item(), 'invalid'];

        $errors = ValidationHandler::validateAndFlatten($order);

        self::assertArrayHasKey('address', $errors);
        self::assertArrayHasKey('items.0.name', $errors);
        self::assertArrayHasKey('items.1', $errors);
    }

    public function testShippingPackageValidatesNestedDimensions(): void
    {
        ValidationRegistry::register(DimensionDto::class, static fn(RuleSet $rules): array => [
            $rules->number('lengthCm')->label('Length')->min(1)->max(1800),
            $rules->number('widthCm')->label('Width')->min(1)->max(1800),
            $rules->number('heightCm')->label('Height')->min(1)->max(2000),
            $rules->number('weightKg')->label('Weight')->min(1)->max(1000),
        ]);
        ValidationRegistry::register(PackageDto::class, static fn(RuleSet $rules): array => [
            $rules->number('quantity')->min(1)->max(99),
            $rules->string('type')->label('Package Type'),
            $rules->string('description')->optional()->length(1, 50),
            $rules->object('dimensions', DimensionDto::class),
        ]);

        $package = new PackageDto();
        $package->quantity = 1;
        $package->type = 'Pallet';
        $package->description = 'Package';

        $errors = ValidationHandler::validateAndFlatten($package);

        self::assertArrayHasKey('dimensions', $errors);
        self::assertSame('dimensions is required.', $errors['dimensions']);

        $package->dimensions = new DimensionDto();
        $errors = ValidationHandler::validateAndFlatten($package);

        self::assertArrayHasKey('dimensions.lengthCm', $errors);
        self::assertArrayHasKey('dimensions.widthCm', $errors);
        self::assertArrayHasKey('dimensions.heightCm', $errors);
        self::assertArrayHasKey('dimensions.weightKg', $errors);
    }

    public function testShippingValidatesDimensionsInsideUuidKeyedPackages(): void
    {
        ValidationRegistry::register(DimensionDto::class, static fn(RuleSet $rules): array => [
            $rules->number('lengthCm')->label('Length')->min(1)->max(1800),
            $rules->number('widthCm')->label('Width')->min(1)->max(1800),
            $rules->number('heightCm')->label('Height')->min(1)->max(2000),
            $rules->number('weightKg')->label('Weight')->min(1)->max(1000),
        ]);
        ValidationRegistry::register(PackageDto::class, static fn(RuleSet $rules): array => [
            $rules->number('quantity')->min(1)->max(99),
            $rules->string('type')->label('Package Type'),
            $rules->string('description')->optional()->length(1, 50),
            $rules->object('dimensions', DimensionDto::class),
        ]);
        ValidationRegistry::register(FreightDto::class, static fn(RuleSet $rules): array => [
            $rules->objectArray('packages', PackageDto::class)->min(1),
        ]);

        $package = new PackageDto();
        $package->quantity = 1;
        $package->type = 'Pallet';
        $package->description = 'Package';
        $package->dimensions = new DimensionDto();

        $freight = new FreightDto();
        $freight->packages = ['822dc977-2285-4cca-9967-4c5851448955' => $package];

        $errors = ValidationHandler::validateAndFlatten($freight);

        self::assertArrayHasKey(
            'packages.822dc977-2285-4cca-9967-4c5851448955.dimensions.lengthCm',
            $errors
        );
        self::assertArrayHasKey(
            'packages.822dc977-2285-4cca-9967-4c5851448955.dimensions.widthCm',
            $errors
        );
        self::assertArrayHasKey(
            'packages.822dc977-2285-4cca-9967-4c5851448955.dimensions.heightCm',
            $errors
        );
        self::assertArrayHasKey(
            'packages.822dc977-2285-4cca-9967-4c5851448955.dimensions.weightKg',
            $errors
        );
    }

    public function testListenersFireOnceForEachPublicValidateCall(): void
    {
        $listener = new TestListener();
        ValidationHandler::addListener($listener);
        ValidationRegistry::register(User::class, static fn(RuleSet $rules): array => [
            $rules->string('firstName'),
        ]);

        ValidationHandler::validate(new User());

        self::assertSame(1, $listener->beforeCount);
        self::assertSame(1, $listener->afterCount);
    }
}

final class TestListener implements ValidationListener
{
    public int $beforeCount = 0;
    public int $afterCount = 0;

    public function beforeValidate(object $instance): void
    {
        $this->beforeCount++;
    }

    public function afterValidate(object $instance, array $errors): void
    {
        $this->afterCount++;
    }
}

final class User
{
    public string $firstName = '';
    public string $name = '';
}

final class PrivateUser
{
    private string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function name(): string
    {
        return $this->name;
    }
}

final class Address
{
    public string $street = '';
}

final class Item
{
    public string $name = '';
}

final class Order
{
    public ?Address $address = null;

    /** @var list<Item> */
    public array $items = [];
}

final class Registration
{
    public string $password = '';
    public string $passwordConfirmation = '';
    public string $username = '';
    public string $accountType = '';
    public ?string $companyName = null;
    public ?string $individualId = null;
    public ?string $nickname = null;
    public ?string $businessName = null;
}

final class MalformedOrder
{
    public mixed $address = null;

    /** @var list<mixed> */
    public array $items = [];
}

final class DimensionDto
{
    public ?float $lengthCm = null;
    public ?float $widthCm = null;
    public ?float $heightCm = null;
    public ?float $weightKg = null;
    public ?float $volume = null;
}

final class PackageDto
{
    public int $quantity = 0;
    public string $type = '';
    public ?string $description = null;
    public ?DimensionDto $dimensions = null;
}

final class FreightDto
{
    /** @var array<string, PackageDto> */
    public array $packages = [];
}

enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
