<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RoundlyConsulting\Contacts\Enums\ContactType;
use RoundlyConsulting\Contacts\Exceptions\InvalidContactValue;
use RoundlyConsulting\Contacts\Models\Contact;
use RoundlyConsulting\Contacts\Rules\ValidContactValue;
use RoundlyConsulting\Contacts\Support\ContactKind;
use RoundlyConsulting\Contacts\Support\ContactsConfig;
use RoundlyConsulting\Contacts\Support\VCardExporter;
use RoundlyConsulting\PackageToolkit\Exceptions\InvalidConfigurationException;

/*
 * The contract fixtures the Rust twin (contacts-for-rust-laravel) copies byte-identical: the
 * package table's SQLite schema, the normalised value and verdict of every kind over a fixed
 * input set, the default-country-code reader, vCard output, kind labels and icons, and a bcrypt
 * verification hash. Run with CONTACTS_WRITE_CONTRACT=1 to rewrite them.
 */

function contactsContract(string $name, string $actual): void
{
    $path = __DIR__.'/../Fixtures/contract/'.$name;

    if (getenv('CONTACTS_WRITE_CONTRACT') === '1') {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $actual);
    }

    expect($actual)->toBe((string) file_get_contents($path), "contract fixture [{$name}]");
}

/** @param array<mixed> $value */
function contactsContractJson(array $value): string
{
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
}

it('matches the schema contract fixture', function (): void {
    // The fixture is the SQLite schema the Rust twin compares against; other engines report it differently.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The schema fixture is the SQLite dump.');
    }

    $indexes = array_map(static fn (array $index): array => [
        'name' => $index['name'],
        'columns' => $index['columns'],
        'unique' => (bool) $index['unique'],
        'primary' => (bool) $index['primary'],
    ], Schema::getIndexes('contacts'));
    usort($indexes, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    $foreignKeys = array_map(static fn (array $key): array => [
        'columns' => $key['columns'],
        'foreign_table' => $key['foreign_table'],
        'foreign_columns' => $key['foreign_columns'],
        'on_update' => strtolower((string) $key['on_update']),
        'on_delete' => strtolower((string) $key['on_delete']),
    ], Schema::getForeignKeys('contacts'));

    contactsContract('schema.sqlite.json', contactsContractJson([
        'contacts' => [
            'columns' => array_map(static fn (array $column): array => [
                'name' => $column['name'],
                'type' => strtolower((string) $column['type']),
                'nullable' => (bool) $column['nullable'],
                'default' => $column['default'],
                'auto_increment' => (bool) $column['auto_increment'],
            ], Schema::getColumns('contacts')),
            'indexes' => $indexes,
            'foreign_keys' => $foreignKeys,
        ],
    ]));
});

it('matches the values contract fixture', function (): void {
    $long = static fn (string $unit, int $times): string => str_repeat($unit, $times);

    $inputs = [
        'email' => [
            'jane@example.com', ' A.Person@Example.COM ', 'user+tag@example.co.uk', 'user.name@sub.domain.org',
            'x@y', 'user@localhost', 'a@b.c', '1234567890@example.com', '@example.com', 'user@', 'user',
            'user@@example.com', 'user@exa mple.com', '.user@example.com', 'user.@example.com', 'us..er@example.com',
            'user@.example.com', 'user@example..com', 'user@example.com.', 'user@-example.com', 'user@example-.com',
            'user@exa_mple.com', '"quoted"@example.com', '"quoted space"@example.com', '"unclosed@example.com',
            '""@example.com', '"a\"b"@example.com', 'a"b"@example.com', 'user(comment)@example.com',
            '(comment)user@example.com', 'user@(comment)example.com', 'user@example.com (comment)',
            'a(b@example.com', 'a)b@example.com', 'user@example.com)', 'user@[127.0.0.1]', 'user@[IPv6:2001:db8::1]',
            'user@[IPv6:::1]', 'user@[300.0.0.1]', 'user@[1.2.3.4]x', 'user@[abc]', 'user@[1.2.3.4', 'üñîçøðé@example.com',
            'user@münchen.de', 'Ünïcödé@ÉXAMPLE.COM', 'user@xn--mnchen-3ya.de', 'a\\b@example.com', 'a\\@b@example.com',
            'user name@example.com', "user\t@example.com", 'user @example.com', 'user@ example.com', 'user@example .com',
            'user,name@example.com', 'user;name@example.com', 'user<name@example.com', 'user>name@example.com',
            'user:name@example.com', 'user[name@example.com', 'user]name@example.com',
            "!#$%&'*+-/=?^_`{|}~@example.com", 'user@123.123.123.123', 'user@example.com/path', 'user@exa\\mple.com',
            '€@example.com', 'user@exam€ple.com', 'user@example.c€m', 'user¡@example.com', 'user¿@example.com',
            'user@ex¿ample.com', "user\x01@example.com", "user@exam\x7Fple.com", "user\u{00A0}name@example.com",
            'user@exa--mple.com', 'user@1example.com', 'user@example.123', 'user@sub-.example.com', 'user@[]',
            'user@example.com@', 'user..@example.com', 'user@example.com.,', 'user@e', 'user@123',
            'İSTANBUL@example.com', 'ﬀ@example.com', '"quoted\\"escape"@example.com', '"a b"c@example.com',
            $long('a', 64).'@example.com', $long('a', 65).'@example.com', 'user@'.$long('a', 63).'.com',
            'user@'.$long('a', 64).'.com', 'user@example.'.$long('b', 62), 'user@example.'.$long('b', 63),
            $long('a', 64).'@'.$long('b', 63).'.'.$long('c', 63).'.'.$long('d', 58).'.com',
            $long('a', 64).'@'.$long('b', 63).'.'.$long('c', 63).'.'.$long('d', 59).'.com',
            'user@ü'.$long('a', 60).'.com', 'user@ü'.$long('a', 62).'.com',
        ],
        'phone' => [
            '+421 900 123 456', '+421900123456', '0900 123 456', '900 123 456', '00421900123456', '+44 (0)20 7946 0958',
            '+44(0)2079460958', '+44 (0) 20 7946 0958', '(0)20 7946 0958', '+1-264-555-0100', '+421 900-123/456',
            '+421 (900) 123 456', 'tel:+421900123456', 'abc', '', '   ', '+', '+0123456789', '0039 06 1234 5678',
            '06 1234 5678', '1234567', '123456', '+123456789012345', '+1234567890123456', '  +421 900 123 456  ',
            '+٣٤٥ 900 123 456', '00', '0', '0000000000', "+421\t900\n123 456", '+421 ext. 900 123 456',
        ],
        'url' => [
            'example.com', 'http://example.com', 'https://example.com/path?q=1#frag', 'ftp://files.example.com',
            'mailto:jane@example.com', 'javascript:alert(1)', 'HTTPS://EXAMPLE.COM', 'https://exa mple.com',
            'https://localhost:8080', 'https://127.0.0.1', 'https://[::1]:80/', 'https://[2001:db8::1]/',
            'https://münchen.de', 'https://xn--mnchen-3ya.de', 'https://example.com:abc', 'https://-example.com',
            'https://example', 'custom+scheme://host', 'unknownscheme://example.com', 'https://user:pass@example.com',
            'https://user@example.com', 'https://example.com/ü', 'https://example.com/%zz', 'https://example.com/%20',
            '//example.com', 'www.example.com/path', 'https://example.com.', 'https://a_b.example.com',
            'https://ex!ample.com', 'https://ex$ample.com', 'https://exa$mple', 'https://例子.测试', 'https://example.com/?a[]=1',
            'https://example.com/#a/b?c', 'https://example.com:8080/path', 'https://999.999.999.999', 'https://1.2.3',
            '  example.com  ', '', 'https://', 'https://example.com/path with space', 'git+ssh://example.com/repo',
            'ssh://git@example.com:22/repo', 'https://example.com\\path', 'https://ex%41mple.com', 'HtTp://Example.Com',
            'https://example.com/'.$long('a', 250), 'https://a.b.c.d.e.f.example', 'https://example.co\u{0301}m',
            'https://xn--.com', 'https://example.com/~user/(1);x=2', "https://example.com/\u{00A0}",
        ],
        'address' => ['  12 Main St  ', '', '   ', "12 Main St\nBratislava", $long('a', 255), $long('a', 256), $long('ž', 255), $long('ž', 256)],
        'social' => ['@handle', ' https://social.example/jane ', ''],
        'custom' => ['note', "\t\0trimmed\x0B\n", '', "\u{00A0}"],
    ];

    $countryCodes = [null, '421', '39', '378', '+1-264'];

    $cases = [];

    foreach ($inputs as $kind => $values) {
        $type = ContactType::from($kind);
        $codes = $type === ContactType::Phone ? $countryCodes : [null];

        foreach ($codes as $code) {
            config()->set('contacts.default_country_code', $code);

            foreach ($values as $value) {
                $cases[] = [
                    'kind' => $kind,
                    'country_code' => $code,
                    'input' => $value,
                    'normalized' => $type->normalize($value),
                    'valid' => ValidContactValue::passes($type, $value),
                ];
            }
        }
    }

    config()->set('contacts.default_country_code', null);

    contactsContract('values.json', contactsContractJson(['cases' => $cases]));
});

it('matches the country codes contract fixture', function (): void {
    $inputs = ['421', '+421', ' +421 ', '1-264', '1 264', '+1 264', '1', '9999', '12345', '0421', '0', 'SK', 'sk', '', '  ', '+', '4 2 1', '+-', '42a', '++421', '421+', '١٢٣'];

    $cases = [];

    foreach ($inputs as $input) {
        config()->set('contacts.default_country_code', $input);

        try {
            $cases[] = ['input' => $input, 'digits' => ContactsConfig::defaultCountryCode(), 'valid' => true];
        } catch (InvalidConfigurationException) {
            $cases[] = ['input' => $input, 'digits' => null, 'valid' => false];
        }
    }

    config()->set('contacts.default_country_code', null);

    contactsContract('country-codes.json', contactsContractJson(['cases' => $cases]));
});

it('matches the vcard contract fixture', function (): void {
    $build = Closure::bind(
        static fn (array $lines, ?string $fullName, ?array $structured): string => VCardExporter::build($lines, $fullName, $structured),
        null,
        VCardExporter::class,
    );
    $lines = Closure::bind(
        static fn (iterable $contacts): array => VCardExporter::contactLines($contacts),
        null,
        VCardExporter::class,
    );

    $folding = rtrim(str_repeat('Žltá ruža € 😀 ', 12));

    $scenarios = [
        'every kind with registered labels' => [
            'full_name' => 'Jane Doe',
            'structured' => null,
            'contacts' => [
                ['type' => 'email', 'value' => 'jane@example.com', 'label' => 'Work'],
                ['type' => 'phone', 'value' => '+421900000000', 'label' => 'Mobile'],
                ['type' => 'phone', 'value' => '+421900000002', 'label' => 'fax'],
                ['type' => 'url', 'value' => 'https://example.com', 'label' => 'Blog'],
                ['type' => 'address', 'value' => '12 Main St', 'label' => 'HOME'],
                ['type' => 'social', 'value' => '@jane', 'label' => 'Twitter'],
                ['type' => 'custom', 'value' => 'note, with; separators', 'label' => 'Other'],
                ['type' => 'whatsapp', 'value' => '+421900000001', 'label' => null],
            ],
        ],
        'free-text labels and escaping' => [
            'full_name' => "Jane\r\nDoe",
            'structured' => null,
            'contacts' => [
                ['type' => 'phone', 'value' => '+421900000001', 'label' => 'Office, main'],
                ['type' => 'email', 'value' => 'desk@example.com', 'label' => 'Front desk; "A"'],
                ['type' => 'address', 'value' => "12 Main St\r\nFlat 3\rBratislava\nSlovakia", 'label' => '  '],
                ['type' => 'url', 'value' => "https://maps.example.com/?q=48.14,17.10;z=12\x01", 'label' => null],
                ['type' => 'custom', 'value' => "back\\slash\ttab\x07bell", 'label' => null],
                ['type' => 'email', 'value' => '', 'label' => 'Work'],
                ['type' => 'email', 'value' => null, 'label' => 'Work'],
            ],
        ],
        'folding' => [
            'full_name' => null,
            'structured' => null,
            'contacts' => [
                ['type' => 'address', 'value' => $folding, 'label' => null],
                ['type' => 'custom', 'value' => str_repeat('x', 70), 'label' => null],
                ['type' => 'custom', 'value' => str_repeat('x', 69), 'label' => null],
                ['type' => 'custom', 'value' => str_repeat('ž', 80), 'label' => null],
            ],
        ],
        'structured name' => [
            'full_name' => null,
            'structured' => ['Nováková, ml.', 'Jana', 'Mária', 'Dr.', 'PhD'],
            'contacts' => [['type' => 'email', 'value' => 'jana@example.com', 'label' => 'pref']],
        ],
        'structured name with a full name' => [
            'full_name' => 'Jana N.',
            'structured' => ['', 'Ada', '', '', ''],
            'contacts' => [],
        ],
        'default name' => [
            'full_name' => '   ',
            'structured' => null,
            'contacts' => [['type' => 'custom', 'value' => 'note', 'label' => 'ignored']],
        ],
    ];

    $rendered = [];

    foreach ($scenarios as $name => $scenario) {
        $contacts = array_map(static fn (array $row): Contact => new Contact([
            'type' => $row['type'],
            'name' => 'X',
            'value' => $row['value'],
            'label' => $row['label'],
        ]), $scenario['contacts']);

        $rendered[] = [
            'name' => $name,
            ...$scenario,
            'vcard' => $build($lines($contacts), $scenario['full_name'], $scenario['structured']),
        ];
    }

    contactsContract('vcard.json', contactsContractJson(['scenarios' => $rendered]));
});

it('matches the kinds contract fixture', function (): void {
    config()->set('contacts.types', [
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'chat-bubble'],
        'telegram' => [],
        'phone' => ['icon' => 'device-phone-mobile'],
    ]);

    $kinds = [];

    foreach (['en', 'sk'] as $locale) {
        app()->setLocale($locale);

        foreach ([...array_map(static fn (ContactType $type): string => $type->value, ContactType::cases()), 'whatsapp', 'telegram'] as $kind) {
            $type = ContactType::fromValueOrCustom($kind);

            $kinds[] = [
                'locale' => $locale,
                'kind' => $kind,
                'type' => $type->value,
                'label' => ContactKind::label($type, $kind),
                'icon' => ContactKind::icon($type, $kind),
            ];
        }
    }

    app()->setLocale('en');
    config()->set('contacts.types', []);

    $errors = [];

    foreach (['en', 'sk'] as $locale) {
        app()->setLocale($locale);
        $errors[$locale] = [
            'invalid_value' => InvalidContactValue::forType(ContactType::Custom, 'secret', 'whatsapp')->getMessage(),
            'structured_address_kind' => InvalidContactValue::structuredAddressOn('email')->getMessage(),
        ];
    }

    app()->setLocale('en');

    contactsContract('kinds.json', contactsContractJson([
        'defaults' => array_map(static fn (ContactType $type): array => [
            'type' => $type->value,
            'icon' => $type->icon(),
            'label' => $type->label(),
        ], ContactType::cases()),
        'kinds' => $kinds,
        'errors' => $errors,
    ]));
});

it('matches the verification contract fixture', function (): void {
    $fixture = __DIR__.'/../Fixtures/contract/verification.json';

    // bcrypt salts every hash, so the stored hash is minted once and then only checked.
    if (getenv('CONTACTS_WRITE_CONTRACT') === '1' || ! is_file($fixture)) {
        $hash = Hash::make('123456', ['rounds' => 4]);
        $tokenHash = Hash::make(str_repeat('ab', 36), ['rounds' => 4]);
    } else {
        /** @var array{code: array{hash: string}, token: array{hash: string}} $stored */
        $stored = json_decode((string) file_get_contents($fixture), true, 512, JSON_THROW_ON_ERROR);
        $hash = $stored['code']['hash'];
        $tokenHash = $stored['token']['hash'];
    }

    expect(Hash::check('123456', $hash))->toBeTrue()
        ->and(Hash::check('123457', $hash))->toBeFalse()
        ->and(Hash::check(str_repeat('ab', 36), $tokenHash))->toBeTrue()
        ->and(Hash::check(str_repeat('ab', 36).'cd', $tokenHash))->toBeTrue();

    contactsContract('verification.json', contactsContractJson([
        'code' => ['plain' => '123456', 'wrong' => '123457', 'hash' => $hash],
        'token' => ['plain' => str_repeat('ab', 36), 'longer' => str_repeat('ab', 36).'cd', 'hash' => $tokenHash],
    ]));
});
