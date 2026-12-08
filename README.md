# Adopt a Friend

A French-language pet adoption platform. Shelters (*associations*) and private people publish animals looking for a family; visitors search them and send adoption requests, which the animal's managers follow up through a comment thread.

## Features

### Animals
- **Dogs and cats** (Doctrine single-table inheritance: `Animal` → `Dog`, `Cat`). Name, sex, birth date, weight, fur, colour, price, photos, health (vaccinated, sterilised, dewormed), how they get on with dogs, cats and children.
- **Adoption and/or foster family:** each animal looks for an adoptive family, a foster family (*famille d'accueil*), or both.
- **Location:** an address, geocoded to latitude/longitude with OpenStreetMap Nominatim (server side when the browser didn't provide coordinates), stored in PostGIS.
- **Search** with pagination: tabs *Tous / À l'adoption / Famille d'accueil*, filters on species, name, sex, health, fur, colour and affinities, and a radius around an address.
- **Animal page:** photo gallery, health and affinity facts, its organisation, and up to 4 other available animals from the same organisation.
- **Soft delete:** deleting an animal hides it everywhere (search, dashboards, its own pages return 404) but keeps the row and its adoption requests.
- Adopted animals leave the search results automatically.

### Adoption requests
- A logged-in visitor sends a request for an animal. Anonymous visitors are sent to registration first.
- Status `new` → `in progress` → `adopted`; setting `adopted` also marks the animal as adopted.
- Comment thread between the adopter and the animal's managers.
- Lists of requests sent and received on the user dashboard, and per animal.

### Organisations (associations)
- Create an organisation (name, logo, colour, description, signature, address, photos); its creator becomes a member.
- Other users can join an organisation. A user belongs to at most one.
- Organisation page, organisation search, and an organisation dashboard with its animals and received requests.

### Accounts
- Registration and login with email and password.
- User dashboard: my animals, my organisation, my adoption requests.

### Who can do what
Ownership rules live in voters (`src/Security/Voter`), route-level rules in `config/packages/security.yaml`:

| Action | Allowed for |
|---|---|
| Edit or delete an animal, see its adoption requests | The user who posted it, or members of its organisation |
| Read and comment on an adoption request | The adopter, and whoever manages the animal |
| Change an adoption request's status | Whoever manages the animal |
| Edit an organisation | Its members |
| `/user/list` | `ROLE_ADMIN` |

### Other pages
Home page, *À propos*, *Infos légales*, *Plan du site*, and `sitemap.xml`.

## Work in progress

### Open pull requests
Merge them in this order; each one is stacked on the previous.

| PR | What |
|---|---|
| [#24](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/24) | "Sauge & douceur" design system + fixes for pages broken by the Symfony 8 upgrade |
| [#25](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/25) | Access control (voters), soft delete, first functional tests |
| [#26](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/26) | Foster families (replaces [#22](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/22), which can be closed) |

### Features started but not finished
| Feature | Where it stands |
|---|---|
| **Favorites** ([#17](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/17), duplicate [#21](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/21)) | UI only: `pet_card` has a heart button behind `show_fav` (turned off everywhere). No entity, route or "Mes favoris" page yet. |
| **Adoption request status tracking** ([#16](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/16)) | Statuses exist (`new`, `in progress`, `adopted`) and managers can change them. Missing: a "refused" status and the timeline view for the adopter. |
| **Notifications** ([#15](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/15)) | `symfony/notifier` and `symfony/mailer` are installed but nothing sends notifications yet. |
| **Email verification** | Built from the Symfony maker (`EmailVerifier`, `/verify/email`) but sending the email is commented out in `RegistrationController`, and `EmailVerifier` calls `User::getEmail()`, which doesn't exist. Needs fixing before turning it back on. |
| **Adoption request filters** ([#10](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/10)) | Not started. |
| **Dog search filters** ([#9](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/9)) | Reported broken; not re-checked since the redesign. |
| **Assigning an animal** ([#11](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/11)) | Partly there: a new animal is assigned to its creator and to the creator's organisation. Choosing between the two is not possible yet. |
| **Organisation logo upload** ([#14](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/14)) | Bug: `Organisation::setLogo()` mixes file paths and uploaded files. |
| **Listing location** ([#13](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/13)) | Done by [#20](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/20); the issue can be closed. |
| **Rector** ([#18](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/18)) | Not installed yet. |

### Leftovers in the code
- **Organisation delete:** the "Supprimer" button on the organisation card does nothing.
- **Footer:** "Comment adopter" and the social links point to `#`.
- **`AnimalListener::prePersist`** is an empty TODO (meant to set the manager and organisation on persist).
- **Unused code:** `SlugTrait`, `ViewTrait`, `AddressTrait`, `TimestampableTrait`, the dog breed list (`Utils/Animal/Dog/Bread.php`), and `AnimalRepository::syncGeography()` (which references a `$db` property that doesn't exist).
- **Admin:** `ROLE_ADMIN` exists but there is no admin interface.
- **Local branches** `test/claude-test` and `update-symfony-8` (May 2026) look like early Symfony 8 attempts superseded by [#23](https://github.com/guillaumeprost/AdoptAFriend2.0/pull/23).

## Tech stack
- PHP 8.4, Symfony 8.0, Doctrine ORM 3
- PostgreSQL 17 with PostGIS (`longitude-one/doctrine-spatial`)
- Twig, Bootstrap 5, Sass (`symfonycasts/sass-bundle`), AssetMapper, Stimulus
- Gedmo extensions (timestampable)
- PHPUnit 11, PHPStan, PHP_CodeSniffer
- GitHub Actions CI (`.github/workflows/ci.yml`): lints config, Twig and the service container, builds Sass, runs migrations and tests against a PostGIS service.

## Getting started

Requirements: PHP 8.4 (`pdo_pgsql`, `intl`), Composer, Docker, and optionally the [Symfony CLI](https://symfony.com/download).

```bash
composer install

# Database: PostgreSQL + PostGIS
docker run -d --name aaf-db -p 5433:5432 \
  -e POSTGRES_USER=user -e POSTGRES_PASSWORD=pass -e POSTGRES_DB=adopt \
  postgis/postgis:17-3.4

# Point the app at it (git-ignored)
echo 'DATABASE_URL="postgresql://user:pass@127.0.0.1:5433/adopt?charset=utf8"' > .env.local

php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n   # sample users, organisations and dogs

php bin/console sass:build --watch          # in another terminal
symfony serve                               # or: php -S localhost:8000 -t public
```

Fixture accounts: `test@test.com` / `testtest` and `bruce@wayne.com` / `batmanroxx`.

Uploaded photos go to `public/upload/` (git-ignored).

## Tests

Functional tests (`tests/Functional`) run against a separate `adopt_test` database. Each test runs in a transaction that is rolled back.

```bash
cp .env.local .env.test.local    # same server; Doctrine appends "_test" to the database name
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test -n

php vendor/bin/phpunit
```

Other checks:

```bash
php vendor/bin/phpstan analyse --memory-limit=1G
php bin/console lint:twig templates
php bin/console lint:container
```

## Project layout

```
src/
  Controller/        Animal, AdoptionRequest, Organisation, User, Registration, Security, Page, Home
  Entity/            Animal/ (Animal, Dog, Cat), AdoptionRequest/ (AdoptionRequest, Comment),
                     Organisation, User, ValueObject/ (Address, GeoPoint)
  Form/Type/         Entity forms, and Search/ for the search forms
  Model/             Search criteria objects (SearchAnimal, SearchOrganisation)
  Repository/        Queries: search, radius search, "other animals"…
  Security/Voter/    Who can manage animals, adoption requests, organisations
  Service/           FileService (uploads), GeocoderService (Nominatim)
templates/
  components/        Design-system Twig components (pet_card, badge, button, …)
assets/styles/       Sass: design tokens (_tokens), components, pages
migrations/          Doctrine migrations
tests/Functional/    Functional tests (DatabaseWebTestCase base class)
```
