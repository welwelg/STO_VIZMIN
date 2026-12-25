<?php

namespace App\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * An uploaded Excel file on the default disk. On the server that is online
 * storage, and the Excel reader only opens files on its own computer.
 *
 * @property string $path In the private storage.
 */
trait HasStoredFile
{
    /**
     * Reads a temporary copy of the file, and removes the copy after.
     *
     * @template T
     *
     * @param  callable(string): T  $read  Gets the full path of the copy.
     * @return T
     */
    public function readFile(callable $read): mixed
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'upload');

        try {
            // Without the stored file the copy stays empty, which the readers
            // report as a file that cannot be read.
            file_put_contents($copy, Storage::disk()->readStream($this->path) ?? '');

            return $read($copy);
        } finally {
            File::delete($copy);
        }
    }
}
