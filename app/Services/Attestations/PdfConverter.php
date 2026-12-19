<?php

namespace App\Services\Attestations;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * LibreOffice headless docx → pdf (spec §6.2). One throw-away profile per call so concurrent runs never share a lock.
 * Not final: feature tests bind a subclass whose convert() throws, to cover the controller's failure paths.
 */
class PdfConverter
{
    private string $binary;

    public function __construct(?string $binary = null)
    {
        $this->binary = $binary ?? (string) config('services.soffice.path', 'soffice');
    }

    public function available(): bool
    {
        if (str_contains($this->binary, '/')) {
            return is_executable($this->binary);
        }

        return (new ExecutableFinder)->find($this->binary) !== null;
    }

    /**
     * Converts several files (Word documents or images) of one directory in a single LibreOffice
     * run. Nothing is thrown for a file that fails: the caller checks which PDFs exist.
     *
     * @param  list<string>  $paths  files of the same directory, with distinct base names
     * @return array<string, ?string> input path => path of its PDF, or null when it was not produced
     */
    public function convertMany(array $paths): array
    {
        $out = array_fill_keys($paths, null);
        if ($paths === [] || ! $this->available()) {
            return $out;
        }
        $dir = dirname($paths[0]);
        $profile = $dir.'/lo-profile-'.Str::random(12);
        File::ensureDirectoryExists($profile);
        try {
            $process = new Process([$this->binary, '--headless', '--norestore', '-env:UserInstallation=file://'.$profile,
                '--convert-to', 'pdf', '--outdir', $dir, ...$paths]);
            $process->setWorkingDirectory($dir);
            $process->setTimeout(240);
            $process->run();
        } catch (\Throwable $e) {
            report($e);
        } finally {
            File::deleteDirectory($profile);
        }
        foreach ($paths as $path) {
            $pdf = preg_replace('/\.[^.\/]+$/', '', $path).'.pdf';
            $out[$path] = is_file($pdf) && filesize($pdf) > 0 ? $pdf : null;
        }

        return $out;
    }

    /** @return string path of the PDF, next to the input file */
    public function convert(string $docxPath): string
    {
        if (! $this->available()) {
            throw new RuntimeException("LibreOffice binary not available: {$this->binary}");
        }
        $dir = dirname($docxPath);
        $profile = $dir.'/lo-profile-'.Str::random(12);
        File::ensureDirectoryExists($profile);
        try {
            $process = new Process([$this->binary, '--headless', '--norestore', '-env:UserInstallation=file://'.$profile,
                '--convert-to', 'pdf', '--outdir', $dir, $docxPath]);
            $process->setWorkingDirectory($dir);
            $process->setTimeout(90);
            $process->run();
            $pdf = substr($docxPath, 0, -5).'.pdf';
            if (! $process->isSuccessful() || ! is_file($pdf)) {
                if (is_file($pdf)) {
                    @unlink($pdf);
                }
                throw new RuntimeException('PDF conversion failed: '.trim($process->getErrorOutput().' '.$process->getOutput()));
            }

            return $pdf;
        } finally {
            File::deleteDirectory($profile);
        }
    }
}
