<?php

namespace App\Console\Commands;

use App\Models\UploadedFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupExpiredFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'files:cleanup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up expired uploaded files and test results';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting cleanup of expired files...');

        // Get expired files
        $expiredFiles = UploadedFile::where('expires_at', '<', now())->get();

        $deletedCount = 0;

        foreach ($expiredFiles as $file) {
            try {
                // Delete physical file
                if (Storage::disk('local')->exists($file->file_path)) {
                    Storage::disk('local')->delete($file->file_path);
                }

                // Delete related test generation results
                foreach ($file->testGenerationJobs as $job) {
                    if ($job->result_file_path && Storage::disk('local')->exists($job->result_file_path)) {
                        Storage::disk('local')->delete($job->result_file_path);
                    }
                }

                // Delete database record (cascade will delete jobs)
                $file->delete();

                $deletedCount++;
            } catch (\Exception $e) {
                $this->error("Failed to delete file {$file->id}: " . $e->getMessage());
            }
        }

        $this->info("Cleanup completed. Deleted {$deletedCount} expired files.");

        return Command::SUCCESS;
    }
}
