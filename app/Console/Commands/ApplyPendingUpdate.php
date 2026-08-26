<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Apply a pending website update without anyone clicking a link.
 *
 * Extracting a ZIP on the server only places files — it cannot run the
 * database migration or clear the caches, which is why the installer has
 * until now needed one click at /website-redesign/apply.php.
 *
 * This command looks for that installer and runs it, so once the one-minute
 * scheduler cron is configured, every future upload applies itself within a
 * minute of being extracted. The manual link keeps working for anyone who
 * would rather not wait.
 */
class ApplyPendingUpdate extends Command
{
    protected $signature = 'cargobridge:apply-update';

    protected $description = 'Apply a pending website update that was uploaded and extracted but not yet installed.';

    public function handle(): int
    {
        $installer = dirname(base_path()).'/public_html/website-redesign/apply.php';

        if (! is_file($installer)) {
            $this->info('No pending update to apply.');

            return self::SUCCESS;
        }

        // The installer prints an HTML report; swallow it in CLI.
        ob_start();
        include $installer;
        ob_end_clean();

        if (is_file($installer)) {
            $this->error('A pending update exists but could not be applied. Check the report at /website-redesign/apply.php.');

            return self::FAILURE;
        }

        $this->info('Pending update applied: files copied, database migrated, caches cleared.');

        return self::SUCCESS;
    }
}
