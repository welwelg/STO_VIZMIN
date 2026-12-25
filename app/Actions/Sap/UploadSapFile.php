<?php

namespace App\Actions\Sap;

use App\Enums\SapImportStatus;
use App\Jobs\ReadSapFile;
use App\Models\SapImport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Keeps one record for each file. The same file again is compared with the
 * system as it is now, instead of being added twice.
 */
class UploadSapFile
{
    public function __construct(private QueueSapFile $queueFile) {}

    /**
     * @throws ValidationException
     */
    public function handle(UploadedFile $file, User $user): SapImport
    {
        $hash = (string) hash_file('sha256', $file->getRealPath());
        $existing = SapImport::query()->firstWhere('file_hash', $hash);

        if ($existing !== null) {
            $this->queueFile->handle($existing);

            return $existing;
        }

        $path = $file->storeAs('sap', Str::uuid().'.xlsx', 'local');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The server could not save this file. Ask the admin to check the storage folder.')]);
        }

        try {
            $sapImport = SapImport::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'file_name' => Str::limit($file->getClientOriginalName(), 250),
                'path' => $path,
                'file_hash' => $hash,
                'status' => SapImportStatus::Queued,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone uploaded the same file at the same moment.
            Storage::disk('local')->delete($path);

            return SapImport::query()->where('file_hash', $hash)->firstOrFail();
        }

        ReadSapFile::dispatch($sapImport);

        return $sapImport;
    }
}
