<?php

namespace App\Services;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Joins PDF files into one with Ghostscript. Not final: tests may bind a subclass. */
class PdfMerger
{
    private string $binary;

    public function __construct(?string $binary = null)
    {
        $this->binary = $binary ?? (string) config('services.ghostscript.path', 'gs');
    }

    public function available(): bool
    {
        if (str_contains($this->binary, '/')) {
            return is_executable($this->binary);
        }

        return (new ExecutableFinder)->find($this->binary) !== null;
    }

    /**
     * @param  list<string>  $pdfs  in the order they should appear
     * @return bool false when Ghostscript is missing or could not read one of the files
     */
    public function merge(array $pdfs, string $output): bool
    {
        if ($pdfs === [] || ! $this->available()) {
            return false;
        }
        try {
            $process = new Process([$this->binary, '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=pdfwrite',
                '-dAutoRotatePages=/None', '-sOutputFile='.$output, ...$pdfs]);
            $process->setTimeout(240);
            $process->run();
            if ($process->isSuccessful() && is_file($output) && filesize($output) > 0) {
                return true;
            }
            report(new \RuntimeException('PDF merge failed: '.trim($process->getErrorOutput().' '.$process->getOutput())));
        } catch (\Throwable $e) {
            report($e);
        }
        @unlink($output);

        return false;
    }
}
