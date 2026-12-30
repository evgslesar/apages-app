<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

class TailwindCompiler
{
    /**
     * Compile the utilities used by the given HTML into a minified stylesheet.
     */
    public function compile(string $html): string
    {
        $tempDirectory = storage_path('app/temp_build');
        File::ensureDirectoryExists($tempDirectory);

        $token = Str::random(16);
        $htmlPath = "{$tempDirectory}/landing_{$token}.html";
        $inputCssPath = "{$tempDirectory}/landing_{$token}.css";
        $outputCssPath = "{$tempDirectory}/landing_{$token}.out.css";

        File::put($htmlPath, $html);
        File::put($inputCssPath, $this->inputCss($token));

        try {
            $result = Process::timeout(60)
                ->env($this->environment())
                ->run($this->command($inputCssPath, $outputCssPath));

            if ($result->failed()) {
                throw new RuntimeException(
                    'Tailwind compilation failed: '.trim($result->errorOutput() ?: $result->output()),
                );
            }

            if (! File::exists($outputCssPath)) {
                throw new RuntimeException('Tailwind compilation produced no output file.');
            }

            return File::get($outputCssPath);
        } finally {
            File::delete([$htmlPath, $inputCssPath, $outputCssPath, $outputCssPath.'.map']);
        }
    }

    /**
     * Build an explicit child environment for Node.
     *
     * Symfony derives the child environment from the intersection of getenv()
     * and $_SERVER, which is incomplete under HTTP on Windows and makes Node
     * 22+ abort during its startup CSPRNG self-check. Only variables required
     * by Node and native Tailwind binaries are forwarded, so application
     * secrets from .env are not exposed to the build process.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        $environment = [];

        foreach ([
            'PATH', 'SystemRoot', 'ComSpec', 'PATHEXT', 'WINDIR',
            'APPDATA', 'LOCALAPPDATA', 'ProgramFiles', 'ProgramFiles(x86)', 'ProgramData',
            'HOME', 'HOMEDRIVE', 'HOMEPATH', 'USERPROFILE', 'TEMP', 'TMP',
        ] as $name) {
            $value = getenv($name);

            if (is_string($value) && $value !== '') {
                $environment[$name] = $value;
            }
        }

        if (! isset($environment['HOME']) && isset($environment['USERPROFILE'])) {
            $environment['HOME'] = $environment['USERPROFILE'];
        }

        return $environment;
    }

    private function inputCss(string $token): string
    {
        $base = File::get(resource_path('css/landing-input.css'));

        return $base.PHP_EOL.'@source "./landing_'.$token.'.html";'.PHP_EOL;
    }

    /**
     * @return list<string>
     */
    private function command(string $inputCssPath, string $outputCssPath): array
    {
        $cliPath = base_path('node_modules/@tailwindcss/cli/dist/index.mjs');

        if (! File::exists($cliPath)) {
            throw new RuntimeException('Tailwind CLI is missing. Run "npm install" before building a landing.');
        }

        return [
            $this->nodeBinary(),
            $cliPath,
            '-i', $inputCssPath,
            '-o', $outputCssPath,
            '--minify',
        ];
    }

    private function nodeBinary(): string
    {
        $configured = config('services.tailwind.node');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = ['C:\\Program Files\\nodejs\\node.exe'];
            $localAppData = getenv('LOCALAPPDATA');
            $programFiles = getenv('ProgramFiles');

            if (is_string($localAppData) && $localAppData !== '') {
                $candidates[] = $localAppData.'\\Programs\\nodejs\\node.exe';
            }

            if (is_string($programFiles) && $programFiles !== '') {
                $candidates[] = $programFiles.'\\nodejs\\node.exe';
            }

            foreach ($candidates as $candidate) {
                if (File::exists($candidate)) {
                    return $candidate;
                }
            }
        }

        return 'node';
    }
}
