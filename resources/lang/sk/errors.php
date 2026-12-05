<?php

declare(strict_types=1);

return [
    'invalid_value' => 'Zadaná hodnota nie je platný kontakt typu „:type“.',
    'structured_address_kind' => 'Štruktúrovanú adresu je možné pripojiť iba ku kontaktu typu adresa (zadaný typ: :type).',
    'invalid_verification_token' => 'Overovací kód je neplatný.',
    'verification_expired' => 'Platnosť overovacieho kódu vypršala.',
    'verification_attempts_exceeded' => 'Príliš veľa nesprávnych pokusov o overenie. Vyžiadajte si nový kód.',
    'not_owned' => 'Kontakt nepatrí zadanému vlastníkovi.',
    'primary_requires_owner' => 'Primárny kontakt musí patriť vlastníkovi.',
    'primary_trashed' => 'Odstránený kontakt nemôže byť primárny.',
    'unknown_relationship_kind' => 'Neznámy druh vzťahu [:kind].',
    'related_to_self' => 'Kontakt nemôže byť vo vzťahu sám so sebou.',
    'contact_not_found' => 'Kontakt s kľúčom [:id] neexistuje.',
    'unsupported_owner_key' => 'Vlastník [:owner] má kľúč, ktorý tabuľka kontaktov nedokáže uložiť (CONTACTS_KEY_TYPE je :type).',
];
