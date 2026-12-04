<?php

namespace App\Services;

/** What a new CMS password must be like (the old CMS's rules). */
class PasswordRules
{
    /** Why the password can't be used, or null when it is fine. */
    public function problem(string $password, string $username): ?string
    {
        return match (true) {
            mb_strlen($password) < 12 => 'Use at least 12 characters.',
            mb_strlen($password) > 128 => 'Use at most 128 characters.',
            (bool) preg_match('/^\d+$/', $password) => 'Digits only is too easy to guess. Mix in letters.',
            count(array_unique(mb_str_split($password))) < 6 => 'Use more different characters.',
            str_contains(mb_strtolower($password), $username) => "Don't put the username in the password.",
            (bool) preg_match('/^(password|qwerty|letmein|admin|welcome)/i', $password) => 'That starts like a very common password.',
            default => null,
        };
    }
}
