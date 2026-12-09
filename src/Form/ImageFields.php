<?php

namespace App\Form;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Upload fields that are NOT mapped to the entity, which stores file names
 * (strings): mapping a FileType onto them broke every edit (#14). The
 * controller reads them and calls FileService.
 *
 * - newImages: photos to add;
 * - removeImages: the stored photos to delete, offered once there are some.
 */
final class ImageFields
{
    public const MAX_SIZE = '8M';

    public static function image(): Image
    {
        return new Image(
            maxSize: self::MAX_SIZE,
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            mimeTypesMessage: 'Formats acceptés : JPG, PNG, WebP ou GIF.',
        );
    }

    /** @param callable(mixed): ?array<string> $currentImages reads the stored names from the form data */
    public static function addImages(FormBuilderInterface $builder, string $label, callable $currentImages, ?string $help = null): void
    {
        $builder->add('newImages', FileType::class, [
            'label' => $label,
            'mapped' => false,
            'multiple' => true,
            'required' => false,
            'help' => $help ?? 'JPG, PNG ou WebP, 8 Mo maximum par photo.',
            'attr' => ['accept' => 'image/*'],
            'constraints' => [new All([self::image()])],
        ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($currentImages): void {
            $images = $event->getData() !== null ? ($currentImages($event->getData()) ?? []) : [];
            if ($images === []) {
                return;
            }
            $choices = [];
            foreach (array_values($images) as $i => $image) {
                $choices['Photo ' . ($i + 1)] = $image;
            }
            $event->getForm()->add('removeImages', ChoiceType::class, [
                'label' => 'Photos à retirer',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => $choices,
            ]);
        });
    }
}
