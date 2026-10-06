<?php

namespace App\Console\Commands;

use App\Models\ApiCredential;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * api:credentials:create <company> <name> [scopes]
 *
 * <company>  company id, slug, or exact name
 * <name>     label for the credential, e.g. "Acme ERP"
 * [scopes]   comma-separated, default "read:packages"
 *
 * Prints the plain token exactly once. After the command exits it is
 * gone from our side — only the hash remains in the database.
 */
class CreateApiCredential extends Command
{
    /** @var string */
    protected $signature = 'api:credentials:create {company : Company id, slug, or exact name} {name : Label for the credential, e.g. "Acme ERP"} {scopes? : Comma-separated scopes, default read:packages}';

    /** @var string */
    protected $description = 'Create an API credential for a customer company. The token is printed once and never stored in plain form.';

    public function handle(): int
    {
        $company = Company::query()
            ->where('id', $this->argument('company'))
            ->orWhere('slug', $this->argument('company'))
            ->orWhere('name', $this->argument('company'))
            ->first();

        if ($company === null) {
            $this->error('No company matches "'.$this->argument('company').'" (id, slug, or name).');

            return self::FAILURE;
        }

        $scopes = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) ($this->argument('scopes') ?: 'read:packages')),
        )));

        [$credential, $plain] = ApiCredential::issue($company, $this->argument('name'), $scopes);

        $this->info('Created API credential for '.$company->name.' ('.$credential->id.')');
        $this->line('Scopes: '.implode(', ', $scopes));
        $this->newLine();
        $this->warn('Store this token now. It is shown once and never available again:');
        $this->newLine();
        $this->info($plain);
        $this->newLine();
        $this->line('Try it:');
        $this->line('  curl -H "Authorization: Bearer '.$plain.'" https://spanhaul.com/api/v1/packages');

        return self::SUCCESS;
    }
}
