<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class FileService
{
    /** Uploads go to public/upload/, whatever directory the server runs from. */
    private readonly string $baseDir;

    public function __construct(
        private readonly SluggerInterface $slugger,
        #[Autowire('%app.upload_dir%')] string $baseDir,
    ) {
        $this->baseDir = $baseDir;
    }

    public function addNewFile(UploadedFile $file, string $directory = ''): string
    {
        $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        $safeFilename = $this->slugger->slug($originalFilename);
        $newFilename = $safeFilename . '-' . uniqid() . '.' . $file->guessExtension();

        $file->move(
            $this->baseDir . $directory,
            $newFilename
        );

        return $newFilename;
    }

    /**
     * New list of stored images: the current ones minus $remove, plus the uploads.
     * Removed files are deleted from the disk.
     *
     * @param list<string>|null  $current
     * @param list<string>       $remove
     * @param list<UploadedFile> $uploads
     *
     * @return list<string>
     */
    public function updateImages(?array $current, array $remove, array $uploads, string $directory): array
    {
        $kept = [];
        foreach ($current ?? [] as $image) {
            if (in_array($image, $remove, true)) {
                $this->delete($image, $directory);
            } else {
                $kept[] = $image;
            }
        }
        foreach ($uploads as $upload) {
            $kept[] = $this->addNewFile($upload, $directory);
        }

        return $kept;
    }

    /** Stores $upload in place of $current (deleted), and returns the new name. */
    public function replace(?string $current, UploadedFile $upload, string $directory): string
    {
        $this->delete($current, $directory);

        return $this->addNewFile($upload, $directory);
    }

    public function delete(?string $name, string $directory): void
    {
        // basename(): a stored name never contains a path, refuse anything else.
        if ($name === null || $name === '' || basename($name) !== $name) {
            return;
        }
        $path = $this->baseDir . $directory . '/' . $name;
        if (is_file($path)) {
            unlink($path);
        }
    }
}
