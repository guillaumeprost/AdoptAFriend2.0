<?php

namespace App\Twig;

use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use Symfony\Component\Asset\Packages;
use Twig\Attribute\AsTwigFunction;

/**
 * URLs of the photos of animals and organisations, with an illustration when
 * there is none. The illustrations are committed in public/images/defaults/;
 * uploads (public/upload/) are not, so a default must never live there.
 */
final class ImageExtension
{
    public const string DEFAULTS = '/images/defaults/';

    public function __construct(private readonly Packages $assets)
    {
    }

    /** The animal's first photo, or the illustration of its species. */
    #[AsTwigFunction('animal_photo')]
    public function animalPhoto(Animal $animal): string
    {
        $images = $animal->getImages() ?? [];

        return $images !== [] ? $this->animalImage($animal, (string) reset($images)) : $this->animalDefault($animal);
    }

    /** One of the animal's stored photos. */
    #[AsTwigFunction('animal_image')]
    public function animalImage(Animal $animal, string $image): string
    {
        return $this->assets->getUrl('/upload/animal/' . $animal->getType() . '/' . $image);
    }

    #[AsTwigFunction('animal_default_photo')]
    public function animalDefault(Animal $animal): string
    {
        return $this->assets->getUrl(self::DEFAULTS . match ($animal->getType()) {
            'dog' => 'animal-dog.svg',
            'cat' => 'animal-cat.svg',
            default => 'animal.svg',
        });
    }

    #[AsTwigFunction('organisation_banner')]
    public function organisationBanner(Organisation $organisation): string
    {
        $images = $organisation->getImages() ?? [];

        return $this->assets->getUrl($images !== []
            ? '/upload/organisation/images/' . reset($images)
            : self::DEFAULTS . 'organisation-banner.svg');
    }

    #[AsTwigFunction('organisation_logo')]
    public function organisationLogo(Organisation $organisation): string
    {
        $logo = $organisation->getLogo();

        return $this->assets->getUrl($logo !== null && $logo !== ''
            ? '/upload/organisation/logo/' . $logo
            : self::DEFAULTS . 'organisation-logo.svg');
    }
}
