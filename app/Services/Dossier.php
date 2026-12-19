<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\User;
use App\Services\Attestations\AttestationDocument;
use App\Services\Attestations\PdfConverter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * An instructor's complete file for one term as a single PDF: the Check List, every document on
 * the checklist (uploaded this term or on file from an earlier one, rejected copies left out) and
 * the (kh-3) attestation of every month. Word files and images are converted to PDF first. When
 * the files cannot be joined (Ghostscript missing, a file that cannot be converted or read), the
 * same files are returned as a ZIP instead, so the download never fails for one bad scan.
 */
class Dossier
{
    public function __construct(
        private ApplicationWorkflow $workflow,
        private ChecklistDocument $checklist,
        private AttestationDocument $attestations,
        private PdfConverter $converter,
        private PdfMerger $merger,
    ) {}

    /** @return array{path: string, merged: bool} a file under generated/tmp, for the caller to send and delete */
    public function build(Application $application, User $by): array
    {
        $disk = Storage::disk('local');
        $dir = 'generated/tmp/dossier-'.$application->id.'-'.Str::random(12);
        $disk->makeDirectory($dir);
        $work = $disk->path($dir);
        $output = $disk->path($dir.'-out');

        try {
            $files = $this->collect($application, $by, $work);

            // LibreOffice on the server converts Word files only, so an image is first placed on
            // a page of a Word file of the same base name; the image itself is kept until its PDF exists.
            $inputs = [];
            foreach ($files as $i => $file) {
                if ($this->isPdf($file)) {
                    continue;
                }
                $inputs[$i] = $this->isImage($file) ? $this->imagePage($file) : $file;
            }
            $converted = $this->converter->convertMany(array_values(array_filter($inputs)));
            foreach ($inputs as $i => $input) {
                if ($input !== null && $input !== $files[$i]) {
                    @unlink($input);
                }
                if ($input !== null && ($converted[$input] ?? null) !== null) {
                    @unlink($files[$i]);
                    $files[$i] = $converted[$input];
                }
            }

            $allPdf = array_filter($files, fn ($f) => ! $this->isPdf($f)) === [];
            if ($allPdf && $this->merger->merge($files, $output.'.pdf')) {
                return ['path' => $output.'.pdf', 'merged' => true];
            }

            $zip = new \ZipArchive;
            $zip->open($output.'.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach ($files as $file) {
                if (! $zip->addFile($file, basename($file))) {
                    throw new \RuntimeException('Failed to add a file to the instructor file.');
                }
            }
            $zip->close();

            return ['path' => $output.'.zip', 'merged' => false];
        } catch (\Throwable $e) {
            @unlink($output.'.pdf');
            @unlink($output.'.zip');
            throw $e;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** @return list<string> the files in their final order, copied into $work under numbered ASCII names */
    private function collect(Application $application, User $by, string $work): array
    {
        $files = [];
        $place = function (string $source, string $name, bool $move) use (&$files, $work): void {
            $target = sprintf('%s/%02d-%s', $work, count($files) + 1, $name);
            $move ? File::move($source, $target) : File::copy($source, $target);
            $files[] = $target;
        };

        $place($this->checklist->build($application, $by), 'checklist.docx', true);

        foreach ($this->workflow->checklist($application) as $code => $row) {
            /** @var ?Document $head */
            $head = $row['document'] ?? $row['source'];
            if ($head === null || $head->status === Document::STATUS_REJECTED) {
                continue;
            }
            foreach ($head->parts()->get() as $part) {
                $source = Storage::disk('local')->path($part->path);
                if (! is_file($source)) {
                    continue;
                }
                $ext = strtolower(pathinfo($part->path, PATHINFO_EXTENSION)) ?: 'pdf';
                $place($source, "{$code}-{$part->part}.{$ext}", false);
            }
        }

        $months = $application->attestations()->with('weeks', 'application.instructor', 'application.term')
            ->orderBy('year')->orderBy('month')->get();
        if ($months->isNotEmpty()) {
            $place($this->attestations->combinedDocx($months), 'attestation.docx', true);
        }

        return $files;
    }

    private function isImage(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true);
    }

    /** A one-page A4 Word file holding the image scaled to fit, next to it; null when the image cannot be read. */
    private function imagePage(string $image): ?string
    {
        try {
            $size = @getimagesize($image);
            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                return null;
            }
            // A4 is 595 x 842 points; 1 cm margins leave 538 x 785, less a little so the page never spills.
            $scale = min(538 / $size[0], 760 / $size[1]);
            $word = new PhpWord;
            $margin = Converter::cmToTwip(1);
            $section = $word->addSection(['marginTop' => $margin, 'marginBottom' => $margin, 'marginLeft' => $margin, 'marginRight' => $margin]);
            $section->addImage($image, ['width' => round($size[0] * $scale), 'height' => round($size[1] * $scale), 'alignment' => Jc::CENTER]);
            $docx = preg_replace('/\.[^.\/]+$/', '', $image).'.docx';
            IOFactory::createWriter($word, 'Word2007')->save($docx);

            return $docx;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function isPdf(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }
}
