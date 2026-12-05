<?php

declare(strict_types=1);

return [
    'invalid_value' => 'The given value is not a valid :type contact.',
    'structured_address_kind' => 'A structured address can only be attached to an address contact (got: :type).',
    'invalid_verification_token' => 'The verification token is invalid.',
    'verification_expired' => 'The verification token has expired.',
    'verification_attempts_exceeded' => 'Too many incorrect verification attempts. Request a new token.',
    'not_owned' => 'The contact does not belong to the given owner.',
    'primary_requires_owner' => 'A primary contact must belong to an owner.',
    'primary_trashed' => 'A deleted contact cannot be primary.',
    'unknown_relationship_kind' => 'Unknown relationship kind [:kind].',
    'related_to_self' => 'A contact cannot be related to itself.',
    'contact_not_found' => 'No contact with the key [:id] exists.',
    'unsupported_owner_key' => 'The owner [:owner] has a key the contacts table cannot store (CONTACTS_KEY_TYPE is :type).',
];
