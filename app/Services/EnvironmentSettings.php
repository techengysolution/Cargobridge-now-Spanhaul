<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class EnvironmentSettings
{
    public function update(array $values): void
    {
        $path = base_path('.env');
        $contents = is_file($path) ? file_get_contents($path) : '';
        if ($contents === false) {
            throw new RuntimeException('The server environment file could not be read.');
        }

        foreach ($values as $name => $value) {
            if (! preg_match('/^[A-Z0-9_]+$/', (string) $name)) {
                throw new RuntimeException('An invalid environment setting was provided.');
            }
            $line = $name.'='.$this->quote((string) $value);
            $pattern = '/^'.preg_quote((string) $name, '/').'=.*$/m';
            $contents = preg_match($pattern, $contents)
                ? preg_replace($pattern, $line, $contents, 1)
                : rtrim($contents)."\n{$line}\n";
        }

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new RuntimeException('The server environment file could not be updated.');
        }
        @chmod($path, 0600);
        @unlink(bootstrap_path('cache/config.php'));
        Artisan::call('config:clear');
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value).'"';
    }
}
