<?php

namespace App\Console\Commands;

use Database\Seeders\Support\SampleDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes one fresh set of the five required files for a demo submission (CLAUDE.md §7 M2, M3).
 * Each set is unique, so the exact-duplicate check (SHA-256) never stops a demo run.
 * Local and evaluation copies only.
 */
class DemoFiles extends Command
{
    protected $signature = 'demo:files';

    protected $description = 'Write five unique sample files (abstract, full paper, IMRAD, transfer of ownership, references) for a demo submission';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }

        $stamp = now()->format('Y-m-d_His');
        $dir = base_path('demo-uploads/'.$stamp);
        File::ensureDirectoryExists($dir);
        $tag = 'Demo set '.$stamp.' '.bin2hex(random_bytes(4));

        File::put("{$dir}/1-abstract.docx", SampleDocuments::docx("Abstract in the URDC format. {$tag}"));
        File::put("{$dir}/2-full-paper.pdf", SampleDocuments::pdf("Full paper. {$tag}"));
        File::put("{$dir}/3-imrad.pdf", SampleDocuments::pdf("IMRAD version. {$tag}"));
        File::put("{$dir}/4-transfer-of-ownership.pdf", SampleDocuments::pdf("Signed Transfer of Ownership Agreement R-12-01. {$tag}"));
        File::put("{$dir}/5-references.docx", SampleDocuments::docx("List of references. {$tag}"));

        $this->info("Five new files are in demo-uploads/{$stamp}");

        return self::SUCCESS;
    }
}
