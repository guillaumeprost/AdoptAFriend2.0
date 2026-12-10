<?php

namespace App\Service;

use App\Entity\Organisation;
use App\Repository\OrganisationRepository;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Readable addresses for the associations' pages (#71): /organisation/{slug}.
 */
final class OrganisationSlugger
{
    /** Paths of the site under /organisation/, never given to an association. */
    public const array RESERVED = [
        'create', 'update', 'dashboard', 'search', 'team', 'forms', 'member', 'leave',
        'join-request', 'invitation', 'rejoindre', 'admin', 'new', 'edit', 'bienvenue',
    ];

    /** @var array<string, true> slugs given during this request, not flushed yet */
    private array $given = [];

    public function __construct(private readonly OrganisationRepository $organisations)
    {
    }

    /** A free slug for this name: "les-amis-des-chats", then "-2", "-3"… */
    public function slugFor(string $name, ?Organisation $for = null): string
    {
        $base = (new AsciiSlugger('fr'))->slug($name)->lower()->truncate(70, '', false)->trim('-')->toString();
        if ($base === '' || !preg_match('/[a-z]/', $base)) {
            $base = trim('association-' . $base, '-');
        }

        $slug = $base;
        for ($n = 2; !$this->isFree($slug, $for); ++$n) {
            $slug = $base . '-' . $n;
        }
        $this->given[$slug] = true;

        return $slug;
    }

    private function isFree(string $slug, ?Organisation $for): bool
    {
        if (in_array($slug, self::RESERVED, true) || isset($this->given[$slug])) {
            return false;
        }
        $owner = $this->organisations->findOneBySlug($slug);

        return $owner === null || $owner === $for;
    }
}
