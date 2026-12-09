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
Built so that associations can handle their requests in one place.

- **Request form:** a logged-in visitor answers a fixed questionnaire (housing, garden, children, other pets, hours alone, experience, availability, phone) and writes a message. Anonymous visitors are sent to registration first. One open request per adopter and animal; managers can't request their own animals; adopted animals take no new requests.
- **Steps:** *Nouvelle → En étude → Rencontre prévue → Acceptée → Adopté*, plus *Refusée* and *Annulée*. Managers move a request one step at a time (a refused request can be reopened), with an optional note shown to the adopter. The adopter can cancel while the request is open.
- **Adoption closes the rest:** confirming an adoption marks the animal as adopted and refuses every other open request for it, with an automatic message.
- **History:** every step change is recorded (who, when, note) and shown with the messages in one timeline, under a progress bar.
- **Messages and internal notes:** adopter and managers exchange messages; managers can also write internal notes that the adopter never sees.
- **Demandes reçues** (`/adoption-request/received`): the work view for associations and individuals. Tabs per step with counts (*À traiter* by default), filter by animal, sort by date, questionnaire summary on each row.
- **Mes demandes** (`/adoption-request/list`): the adopter's requests and where they stand.
- Dashboards show the open requests; the organisation dashboard has one counter per open step.

### Favorites
- Logged-in users save animals with the heart on any card (no page reload) or the button on the animal page, and find them in **Mes favoris** (user menu), most recently added first.
- Deleted animals disappear from favorites; adopted ones stay, with their "Adopté" badge.
- Visitors who are not logged in are sent to the login page.

### Organisations (associations)
- Create an organisation (name, logo, colour, description, signature, address, photos); its creator becomes a member.
- **Joining:** a user asks to join from the organisation's page, with an optional message. A member accepts or refuses it on the **Équipe** page (`/organisation/team`); until then the user has no access. Accepting drops the user's other pending requests. A user belongs to at most one organisation.
- **Leaving:** a member can leave from the Équipe page; the animals stay with the organisation. The last member cannot leave.
- Organisation page, organisation search, and an organisation dashboard with its animals and received requests.

### Rector
- Automated refactoring configured in `rector.php` (PHP 8.4, Symfony, Doctrine, PHPUnit sets, dead code, code quality, types).
- `composer rector` shows the changes (dry run), `composer rector:fix` applies them. Run the tests afterwards.

### Waiting list
- When the association accepts a family, the other requests in progress for the animal (new, under review, meeting) go on the **waiting list** instead of being refused, with a message to the families. The association can also put a request on it by hand.
- The association sees the list on the request page, in the order the requests arrived; "Passer en étude" reactivates one if the adoption falls through. Each family sees its position.
- Once the animal is adopted, the waiting list is closed (requests refused with a message).

### Identification
- On the animal form: identification type (chip, tattoo, not identified) and number. Chip = 15 digits (ISO), tattoo = 6 or 7 letters and digits; spaces, dots and dashes are removed.
- On the animal page, the full number only for those who manage the listing; visitors see it masked (`••••••••••••345`). The adoption contract (#44) uses it.

### Adoption contract
- Once a request is accepted (or the animal adopted), "Contrat d'adoption (PDF)" on the request page gives the association and the adopter a pre-filled contract: the giver (association, or private owner), the adopter, the animal, the fees, the commitments of both sides, the association's signature text, and spaces to sign.
- Generated on the fly with dompdf from `templates/adoption-request/contract.pdf.twig`.

### Foster families
- On a listing looking for a foster family, "Proposer un accueil" sends a **foster request** (on a listing that offers both, the visitor chooses; a foster-only listing only gets foster requests).
- Its questionnaire adds: how long, available from, vet / meeting trips, foster experience.
- Its steps: Nouvelle → En étude → Rencontre prévue → **Accueil en cours** → **Accueil terminé** (plus Refusée / Annulée). The foster family can't cancel a foster in progress; the association ends it.
- In foster care, the animal shows "En famille d'accueil" and **stays adoptable**. Its adoption ends the foster in progress; the foster family itself can adopt it straight from its request ("Confirmer l'adoption").
- "Demandes reçues" has a "Type de demande" filter (`kind=adoption|foster`).

### Request forms of an association
- From its dashboard ("Formulaires de demande", `/organisation/forms`), an association writes its own questions: short / long text, yes-no, drop-down list, multiple choice, number, date, phone; each with a help text and "obligatoire"; reorder them (↑ / ↓).
- One form per kind (adoption / famille d'accueil) can be **active**; the others are drafts. Duplicate, deactivate, delete.
- When an adopter asks for one of its animals, the active adoption form replaces the standard questionnaire (the free message stays). Without an active form, and for animals of private owners, the standard questionnaire is used.
- Answers are stored on the request with the questions as they were (editing a form later never changes past answers) and shown to the association like the standard questionnaire.

### Reports and moderation
- "Signaler cette annonce" on an animal's page and "Signaler" on an association's page, for everyone (visitors may leave an email): reason (fraud, suspected abuse, duplicate, inappropriate, other) and message.
- Super admins handle them in **Administration → Signalements** (`/admin/reports`): new / handled / rejected; hide the listing (the existing soft delete), contact the publisher (mail), mark handled, reject, reopen. Every action is in the admin log.

### Notifications
- A bell in the menu shows the unread count; `/notifications` lists them. Opening one marks it read; "Tout marquer comme lu" clears the badge.
- Sent for the adoption requests (`src/Service/AdoptionWorkflow.php`), never to the person who acted:
  - new request → the animal's manager and the organisation's members;
  - every step (en étude, rencontre, acceptée, adoptée, refusée) → the adopter;
  - cancelled by the adopter → the members;
  - animal adopted through another request → the other candidates;
  - message on a request → the other side (internal notes notify nobody).
- Each notification is also emailed, unless the user unticks "Recevoir les notifications par e-mail" in their profile.

### Map view
- On the search page, "Liste / Carte" (`view=map`) shows the results on an OpenStreetMap map (Leaflet, clustered markers); a click on a marker opens a small card linking to the animal's page.
- The map keeps the active filters and centers on the searched place, with the radius drawn; it is fed by `/animal/search.geojson` (same criteria as the page, at most 500 animals).

### Saved searches and email alerts
- On the results page, "Enregistrer cette recherche" saves the active filters (logged-in users) with a frequency: as soon as an animal matches, or a daily digest. "Mes alertes" (account menu, `/alerts`): rename, change the frequency, turn off, delete.
- Emails are sent by `php bin/console app:alerts:send --frequency=immediate|daily`; schedule it, e.g.:
  ```
  */10 * * * *  php bin/console app:alerts:send --frequency=immediate
  0 8 * * *     php bin/console app:alerts:send --frequency=daily
  ```
- Each email lists the new matching animals (up to 10) and has a signed unsubscribe link that works without logging in.
- Sender: `MAILER_FROM` (default `Adopt a Friend <no-reply@adoptafriend.local>`).

### Species
- Species are declared once, in `App\Animal\Species` (enum): label, icon, entity class, form type, and the discriminator map Doctrine reads. **Adding a species**: an entity class extending `Animal`, a form type extending `AnimalType`, a case and a line in `Species::DISCRIMINATOR_MAP`, plus a migration if it has its own fields.
- `/animal/create/{dog|cat}` opens the form of that species only; the other species are links above it.
- Dogs: size. Cats: mode de vie (intérieur / extérieur / les deux), testé FIV / FeLV. Shown on the animal page; the search filters "Taille (chiens)" and "Mode de vie (chats)".

### Who offers an animal
- An animal belongs **either to an association or to a private person**. A member of an association chooses when publishing: "Publier au nom de [association] / moi-même" (the association by default); someone without an association publishes in their own name.
- An association's animal is managed by its **current members only**: the member who published it loses access when they leave the association.
- Cards and animal pages show "Association X" or "Particulier"; the search has a "Proposé par" filter (`provider=organisation|individual`).
- A member can **entrust** one of their personal animals to their association ("Confier à …" on the animal page); its requests follow.

### Roles in an association
- **Administrateur**: everything a volunteer does, plus the association's page, its team (change roles, remove a member) and join requests. The creator of an association administers it; members who existed before roles became administrators.
- **Bénévole**: publishes and manages the association's animals and handles its adoption requests; sees the team. Accepted candidates become volunteers.
- An association always keeps at least one administrator (the last one can't step down or leave). Deleting an association never deletes its members' accounts.

### Accounts
- Registration and login with email and password.
- **Email confirmation**: a signed link is emailed at sign-up (it works logged out). Until it is followed, a banner reminds the user and offers to resend it (once a minute). Not required for any action yet.
- **Forgotten password** (`/reset-password`): emails a single-use link valid one hour; one email per account every 15 minutes; the answer never tells whether an account exists.
- Emails are sent from `MAILER_FROM` through `MAILER_DSN`; a delivery failure is logged and never breaks the page. In the `test` and `e2e` environments nothing is sent (`null://null`); in e2e, `tests/E2e/MailCatcher.php` writes each email to `var/e2e-mail/` so Playwright can follow its links.
- User dashboard: my animals, my organisation, my adoption requests.

### Super administration (`/admin`)
- For the platform team: `ROLE_SUPER_ADMIN`. Grant the first one with `php bin/console app:super-admin <email>` (`--revoke` to take it back); then from the back-office.
- **Tableau de bord**: users, disabled accounts, organisations, animals (online, adopted, hidden), adoption requests.
- **Utilisateurs**: search; disable / re-enable (a disabled account cannot log in and is logged out at once); grant / revoke super admin; email a password reset link. An admin cannot disable or demote themself.
- **Associations**: list with members and animals; edit through the usual page.
- **Animaux**: all of them, hidden ones included; hide / restore (soft delete, nothing is destroyed); edit through the usual page.
- **Demandes d'adoption**: all of them, filter by step; read any request (moving it through its steps stays the association's business).
- **Journal des actions**: every change made in the back-office or the console (who, when, what).

### Who can do what
Ownership rules live in voters (`src/Security/Voter`), route-level rules in `config/packages/security.yaml`:

| Action | Allowed for |
|---|---|
| Edit or delete an animal, see its adoption requests | The user who posted it, or members of its organisation |
| Read and comment on an adoption request | The adopter, and whoever manages the animal |
| Move an adoption request to another step, write internal notes | Whoever manages the animal |
| Cancel an adoption request | Its adopter, while it is open |
| Edit an organisation | Its members, super admins |

| Edit an organisation, accept or refuse join requests | Its members |
| Ask to join an organisation | Any logged-in user without an organisation |
| Add or remove a favorite, see "Mes favoris" | Any logged-in user, for themselves |
| `/user/list` | `ROLE_ADMIN` |

### Other pages
Home page, *À propos*, *Infos légales*, *Plan du site*, and `sitemap.xml`.

## Work in progress

### Features started but not finished
| Feature | Where it stands |
|---|---|
| **Notifications** ([#15](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/15)) | `symfony/notifier` and `symfony/mailer` are installed but nothing sends notifications yet: adopters and associations don't get an email when a request is sent, moves to another step or gets a message. |
| **Email verification** | Built from the Symfony maker (`EmailVerifier`, `/verify/email`) but sending the email is commented out in `RegistrationController`, and `EmailVerifier` calls `User::getEmail()`, which doesn't exist. Needs fixing before turning it back on. |
| **Dog search filters** ([#9](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/9)) | Reported broken; not re-checked since the redesign. |
| **Assigning an animal** ([#11](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/11)) | Partly there: a new animal is assigned to its creator and to the creator's organisation. Choosing between the two is not possible yet. |
| **Organisation logo upload** ([#14](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/14)) | Bug: `Organisation::setLogo()` mixes file paths and uploaded files. |
| **Rector** ([#18](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/18)) | Not installed yet. |
| **Admin** | `ROLE_ADMIN` exists (it guards `/user/list`) but there is no admin interface. |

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

# Mailpit catches the emails the site sends (inbox: http://localhost:8025)
docker run -d --name aaf-mailpit -p 1025:1025 -p 8025:8025 axllent/mailpit

# Point the app at it (git-ignored)
echo 'DATABASE_URL="postgresql://user:pass@127.0.0.1:5433/adopt?charset=utf8"' > .env.local

php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n   # sample users, organisations and dogs

php bin/console sass:build --watch          # in another terminal
symfony serve                               # or: php -S localhost:8000 -t public
```

Fixture accounts:

| Account | Password | Role |
|---|---|---|
| `admin@adoptafriend.fr` | `superadmin` | Super administrator (`/admin`, with two reports to moderate) |
| `test@test.com` | `testtest` | Administrator of *Association 1*: requests at every step, a join request to answer, cats |
| `benevole@test.com` | `benevole` | Volunteer of *Association 1* |
| `bruce@wayne.com` | `batmanroxx` | Adopter, with two saved searches, and a private person offering a cat |
| `guillaume.prost0@gmail.com` | `adoptme` | Adopter waiting to join *Association 1* |

Uploaded photos go to `public/upload/` (git-ignored).

Emails (address confirmation, forgotten password, notifications, search alerts) are sent to Mailpit: open http://localhost:8025 to read them. Search alerts go out when `php bin/console app:send-search-alerts` runs.

## Tests

Functional tests (`tests/Functional`) run against a separate `adopt_test` database. Each test runs in a transaction that is rolled back.

```bash
cp .env.local .env.test.local    # same server; Doctrine appends "_test" to the database name
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test -n

php vendor/bin/phpunit
```

End-to-end tests (`e2e/`) drive a real Chrome through the main journeys (search, sign-up, adoption request up to adoption, favorites, publishing an animal, mobile) on their own `adopt_e2e` database. See [`e2e/README.md`](e2e/README.md).

```bash
cd e2e && npm ci && npx playwright install chromium   # once
npx playwright test                                    # or --ui to watch them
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
  Entity/            Animal/ (Animal, Dog, Cat), AdoptionRequest/ (AdoptionRequest, its steps and their history, Comment, Questionnaire/),
                     Organisation, User, ValueObject/ (Address, GeoPoint)
  Form/Type/         Entity forms, and Search/ for the search forms
  Model/             Search and filter criteria (SearchAnimal, SearchOrganisation, ReceivedRequestsFilter)
  Repository/        Queries: search, radius search, "other animals"…
  Security/Voter/    Who can manage animals, adoption requests, organisations
  Service/           AdoptionWorkflow (who can move a request where, closing on adoption), FileService (uploads), GeocoderService (Nominatim)
templates/
  components/        Design-system Twig components (pet_card, badge, button, …)
assets/styles/       Sass: design tokens (_tokens), components, pages, adoption (steps, timeline)
migrations/          Doctrine migrations
e2e/                 End-to-end tests (Playwright, Chrome)
tests/Functional/    Functional tests (DatabaseWebTestCase base class)
```
