<?php

namespace App\Service;

use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class FileService
{
    /** Uploads go to public/upload/, whatever directory the server runs from. */
    private readonly string $baseDir;

    public function __construct(
        private readonly SluggerInterface $slugger,
        #[Autowire('%kernel.project_dir%/public/upload/')] string $baseDir,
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

    public function addAnimalImages(Animal $animal, string $type): Animal
    {
        $images = [];

        /** @var UploadedFile $image */
        foreach ($animal->getImages() as $image) {
            $newPath = $this->addNewFile($image, 'animal/' . $type);
            $images[] = $newPath;
        }
        $animal->setImages($images);

        return $animal;
    }

    public function addOrganisationImages(Organisation $organisation): Organisation
    {
        $images = [];
        /** @var UploadedFile $image */
        foreach ($organisation->getImages() as $image) {
            $newPath = $this->addNewFile($image, 'organisation/images');
            $images[] = $newPath;
        }
        $organisation->setImages($images);

        return $organisation;
    }
}
