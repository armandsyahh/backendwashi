<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateJwtSecret extends Command
{
    protected $signature = 'jwt:secret {--force : Ganti secret yang sudah ada (semua pengguna harus login ulang)}';

    protected $description = 'Membuat JWT_SECRET acak di file .env';

    public function handle(): int
    {
        $path = $this->laravel->environmentFilePath();
        $env = (string) file_get_contents($path);

        if (preg_match('/^JWT_SECRET=.+$/m', $env) && ! $this->option('force')) {
            $this->info('JWT_SECRET sudah ada, tidak diubah.');

            return self::SUCCESS;
        }

        $line = 'JWT_SECRET='.bin2hex(random_bytes(32));
        $env = preg_match('/^JWT_SECRET=.*$/m', $env)
            ? preg_replace('/^JWT_SECRET=.*$/m', $line, $env)
            : rtrim($env)."\n\n{$line}\n";

        file_put_contents($path, $env);
        $this->info('JWT_SECRET berhasil dibuat.');

        return self::SUCCESS;
    }
}
