<?php
// share by all validation


// valid phone ksa
function valid_ksa_phone(string $value): string
{
    $digits = preg_replace('/^(\+?966|0)(?=5\d{8}$)/', '', trim($value));
    return preg_match('/^5\d{8}$/', $digits) ? $digits : '';
}

// national address 4 letters then 4 numbers
function normalize_short_address(string $value): string
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
}

function valid_short_address(string $code): bool
{
    return (bool) preg_match('/^[A-Z]{4}\d{4}$/', $code);
}

// check already uses this email
function email_taken(PDO $pdo, string $email, int $exceptId): bool
{
    $stmt = $pdo->prepare('SELECT 1 FROM customers
                           WHERE email = ? AND password_hash IS NOT NULL AND customer_id <> ?');
    $stmt->execute([$email, $exceptId]);
    return (bool) $stmt->fetchColumn();
}

// customer details check for checkout
function customer_field_errors(array $values, bool $required = true): array
{
    $errors = [];
    if (array_key_exists('name', $values)) {
        if ($values['name'] === '') {
            $errors['name'] = 'Please enter your full name.';
        } elseif (mb_strlen($values['name']) > 50) {
            $errors['name'] = 'Name must be 50 characters or fewer.';
        }
    }
    if (array_key_exists('email', $values)) {
        if ($values['email'] === '') {
            $errors['email'] = 'Please enter your email.';
        } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 100) {
            $errors['email'] = 'Please enter a valid email address.';
        }
    }
    if (array_key_exists('phone', $values)) {
        if ($values['phone'] === '') {
            if ($required) {
                $errors['phone'] = 'Please enter your mobile number.';
            }
        } elseif (valid_ksa_phone($values['phone']) === '') {
            $errors['phone'] = 'Enter the 9 digits after +966, starting with 5, like 512345678.';
        }
    }
    if (array_key_exists('address', $values)) {
        if ($values['address'] === '') {
            if ($required) {
                $errors['address'] = 'Please enter your national address.';
            }
        } elseif (!valid_short_address($values['address'])) {
            $errors['address'] = 'The national address is 4 letters then 4 numbers, like RAAA2919.';
        }
    }
    return $errors;
}

function password_problem(string $password): string
{
    if (strlen($password) < 8 || strlen($password) > 72) {
        return 'Password must be 8–72 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password needs at least one capital letter (A–Z).';
    }
    if (!preg_match('/[^A-Za-z0-9\s]/', $password)) {
        return 'Password needs at least one symbol, like ! @ # $ or %.';
    }
    return '';
}
