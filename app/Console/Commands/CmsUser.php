<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PasswordRules;
use Illuminate\Console\Command;

class CmsUser extends Command
{
    protected $signature = 'cms:user
        {username : 3 to 32 letters, digits, dots, dashes or underscores}
        {--remove : Take this person\'s access away}';

    protected $description = 'Add a CMS user, change their password, or remove them';

    public function handle(PasswordRules $rules): int
    {
        $name = strtolower(trim($this->argument('username')));
        if (! preg_match(User::NAME_PATTERN, $name)) {
            $this->error('Use 3 to 32 letters, digits, dots, dashes or underscores.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            if (! User::where('username', $name)->delete()) {
                $this->error("There is no user $name.");

                return self::FAILURE;
            }
            $this->info("Removed $name.");

            return self::SUCCESS;
        }

        // Typed hidden, and only its hash is kept.
        $password = (string) $this->secret('Password (nothing shows as you type)');
        if ($why = $rules->problem($password, $name)) {
            $this->error($why);

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('They did not match.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['username' => $name], ['password' => $password]);
        $this->info($user->wasRecentlyCreated ? "Added $name." : "Changed the password of $name.");

        return self::SUCCESS;
    }
}
