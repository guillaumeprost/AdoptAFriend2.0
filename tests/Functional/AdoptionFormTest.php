<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionForm\AdoptionForm;
use App\Entity\AdoptionForm\FieldType;
use App\Entity\AdoptionForm\FormField;
use App\Entity\AdoptionForm\FormKind;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #35: associations write their own request forms; adopters answer them.
 */
final class AdoptionFormTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $adopter;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    // --- The association side --------------------------------------------

    public function testAMemberWritesAFormWithSeveralQuestions(): void
    {
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/dashboard');
        $crawler = $this->client->click($crawler->selectLink('Formulaires de demande')->link());
        $crawler = $this->client->click($crawler->selectLink('Nouveau formulaire')->link());

        $form = $crawler->selectButton('Enregistrer le formulaire')->form();
        $values = $form->getPhpValues();
        $values['adoption_form']['title'] = 'Notre questionnaire';
        $values['adoption_form']['kind'] = 'adoption';
        // Two questions, the second one first: positions decide the order.
        $values['adoption_form']['fields'] = [
            0 => ['label' => 'Votre logement ?', 'type' => 'choice', 'options' => "Maison\nAppartement\n\nMaison", 'required' => '1', 'help' => '', 'position' => '1'],
            1 => ['label' => 'Votre téléphone', 'type' => 'phone', 'options' => '', 'help' => 'Pour vous appeler', 'position' => '0'],
        ];
        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseRedirects('/organisation/forms');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Formulaire créé');
        self::assertSelectorTextContains('tbody', 'Brouillon');

        $saved = $this->em->getRepository(AdoptionForm::class)->findOneBy(['title' => 'Notre questionnaire']);
        self::assertInstanceOf(AdoptionForm::class, $saved);
        $fields = $saved->getFields()->toArray();
        self::assertSame(['Votre téléphone', 'Votre logement ?'], array_map(fn (FormField $f) => $f->label, $fields));
        self::assertSame([0, 1], array_map(fn (FormField $f) => $f->position, $fields));
        self::assertSame(['Maison', 'Appartement'], $fields[1]->options, 'blank lines and duplicates dropped');
        self::assertTrue($fields[1]->required);
        self::assertFalse($saved->active, 'a new form is a draft');
    }

    public function testInvalidFormsAreRefused(): void
    {
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/forms/new');
        $form = $crawler->selectButton('Enregistrer le formulaire')->form();
        $values = $form->getPhpValues();
        $values['adoption_form']['title'] = '';
        $values['adoption_form']['fields'] = [
            0 => ['label' => 'Une liste sans choix', 'type' => 'choice', 'options' => 'Seul', 'position' => '0'],
            1 => ['label' => '', 'type' => 'text', 'position' => '1'],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Donne un titre à ton formulaire.', $page);
        self::assertStringContainsString('Indique au moins deux choix, un par ligne.', $page);
        self::assertStringContainsString('Chaque question a besoin d&#039;un libellé.', $page);
        self::assertSame(0, $this->em->getRepository(AdoptionForm::class)->count([]));
    }

    public function testOnlyOneActiveFormPerKind(): void
    {
        $first = $this->makeForm('Premier', active: true);
        $second = $this->makeForm('Second');
        $foster = $this->makeForm('Accueil', kind: FormKind::Foster, active: true);
        $this->client->loginUser($this->member);

        $this->formAction('Activer Second');

        self::assertFalse($this->reloadForm($first)->active);
        self::assertTrue($this->reloadForm($second)->active);
        self::assertTrue($this->reloadForm($foster)->active, 'other kinds are not affected');

        $this->formAction('Désactiver Second');
        self::assertFalse($this->reloadForm($second)->active);
    }

    public function testDuplicateAndDelete(): void
    {
        $original = $this->makeForm('Original');
        $this->client->loginUser($this->member);

        $this->formAction('Dupliquer Original');
        $copy = $this->em->getRepository(AdoptionForm::class)->findOneBy(['title' => 'Original (copie)']);
        self::assertInstanceOf(AdoptionForm::class, $copy);
        self::assertCount(2, $copy->getFields());
        self::assertFalse($copy->active);

        $this->formAction('Supprimer Original');
        self::assertNull($this->em->find(AdoptionForm::class, $original->id));
    }

    public function testOnlyTheOrganisationsMembersManageItsForms(): void
    {
        $form = $this->makeForm('Secret');
        $other = $this->createUser('other', $this->createOrganisation('Autre refuge'));
        $this->em->flush();

        $this->client->loginUser($other);
        $this->client->request('GET', '/organisation/forms/' . $form->id . '/edit');
        self::assertResponseStatusCodeSame(403);
        $crawler = $this->client->request('GET', '/organisation/forms');
        self::assertStringNotContainsString('Secret', (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($this->adopter); // no organisation
        $this->client->request('GET', '/organisation/forms');
        self::assertResponseRedirects('/organisation/search');

        $this->client->request('POST', '/organisation/forms/' . $form->id . '/activate', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testVolunteersDontManageTheForms(): void
    {
        $volunteer = $this->createUser('volunteer');
        $this->shelter->addUser($volunteer); // volunteer by default (#32)
        $this->em->flush();

        $this->client->loginUser($volunteer);
        $crawler = $this->client->request('GET', '/organisation/dashboard');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->selectLink('Formulaires de demande'));
        $this->client->request('GET', '/organisation/forms');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/dashboard');
        self::assertCount(1, $crawler->selectLink('Formulaires de demande'));
    }

    // --- The adopter side ----------------------------------------------------

    public function testTheAdopterAnswersTheAssociationsQuestions(): void
    {
        $this->makeForm('Questionnaire du refuge', active: true, withAllTypes: true);
        $this->client->loginUser($this->adopter);

        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());
        self::assertSelectorTextContains('h2', 'Questionnaire du refuge');
        self::assertSelectorNotExists('[name*="questionnaire"]', 'no standard questionnaire');

        // Required questions are checked.
        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $this->client->submit($form, [$this->field($form, 'Votre logement ?') => '', $this->field($form, 'Votre message') => 'Bonjour']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Cette question est obligatoire.');
        self::assertSelectorTextContains('body', 'Choisis au moins une réponse.');

        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());
        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $form[$this->field($form, 'Votre logement ?')] = 'Maison';
        $form[$this->field($form, 'Votre téléphone')] = '06 12 34 56 78';
        $form[$this->field($form, 'Un jardin ?')] = '1';
        $form[$this->field($form, 'Arrivée souhaitée')] = '2027-03-01';
        $form[$this->field($form, 'Nombre d\'enfants')] = '2';
        $this->tick($form, 'Vos animaux', 'Chat');
        $form[$this->field($form, 'Votre message')] = 'Rex nous plaît beaucoup.';
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->client->followRedirect();

        $request = $this->em->getRepository(AdoptionRequest::class)->findOneBy(['adopter' => $this->adopter]);
        self::assertInstanceOf(AdoptionRequest::class, $request);
        self::assertSame('Rex nous plaît beaucoup.', $request->description);
        self::assertSame([
            ['label' => 'Votre logement ?', 'type' => 'choice', 'value' => 'Maison'],
            ['label' => 'Votre téléphone', 'type' => 'phone', 'value' => '06 12 34 56 78'],
            ['label' => 'Un jardin ?', 'type' => 'yesno', 'value' => 'Oui'],
            ['label' => 'Arrivée souhaitée', 'type' => 'date', 'value' => '01/03/2027'],
            ['label' => 'Nombre d\'enfants', 'type' => 'number', 'value' => '2'],
            ['label' => 'Vos animaux', 'type' => 'multiple', 'value' => ['Chat']],
            ['label' => 'Une remarque ?', 'type' => 'textarea', 'value' => null],
        ], $request->answers);
        self::assertSame('06 12 34 56 78', $request->phone());

        // The association reads the answers, and they survive later edits of the form.
        $saved = $this->em->getRepository(AdoptionForm::class)->findOneBy(['title' => 'Questionnaire du refuge']);
        $saved->getFields()->first()->label = 'Question renommée';
        $this->em->flush();

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('body', 'Votre logement ?');
        self::assertSelectorTextContains('body', 'Maison');
        self::assertSelectorTextContains('body', '06 12 34 56 78');
        self::assertSelectorTextNotContains('body', 'Question renommée');
        $this->client->request('GET', '/adoption-request/received');
        self::assertSelectorTextContains('tbody', 'Formulaire de l\'association, 7 réponses');
    }

    public function testAFosterRequestUsesTheFosterForm(): void
    {
        // #33 + #35: each kind of request has its own form.
        $this->rex->setForFoster(true);
        $this->makeForm('Questions adoption', active: true);
        $this->makeForm('Questions accueil', FormKind::Foster, active: true);
        $this->client->loginUser($this->adopter);

        $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId() . '?kind=adoption');
        self::assertSelectorTextContains('h2', 'Questions adoption');

        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId() . '?kind=foster');
        self::assertSelectorTextContains('h1', 'Propose d\'accueillir Rex');
        self::assertSelectorTextContains('h2', 'Questions accueil');
        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $form[$this->field($form, 'Question 1')] = 'Disponible tout l\'été';
        $form[$this->field($form, 'Votre message')] = 'Je peux l\'accueillir.';
        $this->client->submit($form);
        self::assertResponseRedirects();

        $request = $this->em->getRepository(AdoptionRequest::class)->findOneBy(['adopter' => $this->adopter]);
        self::assertSame(\App\Entity\AdoptionRequest\RequestKind::Foster, $request?->kind);
        self::assertSame('Questions accueil', $request->form?->title);
    }

    public function testWithoutAnActiveFormTheStandardQuestionnaireIsUsed(): void
    {
        $this->makeForm('Brouillon'); // not active
        $this->makeForm('Accueil', kind: FormKind::Foster, active: true); // other kind
        $this->client->loginUser($this->adopter);

        $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());

        self::assertSelectorExists('[name="adoption_request_demand[questionnaire][housing]"]');
        self::assertSelectorTextNotContains('body', 'Brouillon');
    }

    public function testAnimalsOfPrivateOwnersUseTheStandardQuestionnaire(): void
    {
        $this->makeForm('Formulaire du refuge', active: true);
        $owner = $this->createUser('owner');
        $private = $this->createDog('Privé', $owner);
        $this->em->flush();
        $this->client->loginUser($this->adopter);

        $this->client->request('GET', '/adoption-request/create/' . $private->getId());

        self::assertSelectorExists('[name="adoption_request_demand[questionnaire][housing]"]');
    }

    // --- helpers ---------------------------------------------------------

    private function makeForm(string $title, FormKind $kind = FormKind::Adoption, bool $active = false, bool $withAllTypes = false): AdoptionForm
    {
        $form = new AdoptionForm($this->shelter);
        $form->title = $title;
        $form->kind = $kind;
        $form->setActive($active);
        $questions = $withAllTypes ? [
            ['Votre logement ?', FieldType::Choice, true, ['Maison', 'Appartement']],
            ['Votre téléphone', FieldType::Phone, true, []],
            ['Un jardin ?', FieldType::YesNo, true, []],
            ['Arrivée souhaitée', FieldType::Date, false, []],
            ['Nombre d\'enfants', FieldType::Number, false, []],
            ['Vos animaux', FieldType::MultipleChoice, true, ['Chat', 'Chien', 'Aucun']],
            ['Une remarque ?', FieldType::Textarea, false, []],
        ] : [
            ['Question 1', FieldType::Text, true, []],
            ['Question 2', FieldType::Textarea, false, []],
        ];
        foreach ($questions as $i => [$label, $type, $required, $options]) {
            $field = new FormField();
            $field->label = $label;
            $field->type = $type;
            $field->required = $required;
            $field->options = $options;
            $field->position = $i;
            $form->addField($field);
        }
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    private function formAction(string $ariaLabel): void
    {
        $crawler = $this->client->request('GET', '/organisation/forms');
        $button = $crawler->filter(sprintf('button[aria-label="%s"]', $ariaLabel));
        self::assertCount(1, $button, $ariaLabel);
        $this->client->submit($button->form());
        self::assertResponseRedirects('/organisation/forms');
        $this->em->clear();
    }

    private function reloadForm(AdoptionForm $form): AdoptionForm
    {
        $this->em->clear();
        $fresh = $this->em->find(AdoptionForm::class, $form->id);
        self::assertInstanceOf(AdoptionForm::class, $fresh);

        return $fresh;
    }

    /** Name of the field labelled $label in the request form. */
    private function field(\Symfony\Component\DomCrawler\Form $form, string $label): string
    {
        $crawler = $this->client->getCrawler();
        if ($label === 'Votre message') {
            return 'custom_demand[description]';
        }
        $legendOrLabel = $crawler->filterXPath(sprintf('//label[normalize-space(text())="%1$s"] | //legend[normalize-space(text())="%1$s"]', $label))->first();
        self::assertCount(1, $legendOrLabel, $label);
        $for = $legendOrLabel->attr('for') ?? $legendOrLabel->ancestors()->filter('fieldset')->first()->filter('[id]')->first()->attr('id');
        $name = $crawler->filter('#' . $for)->attr('name') ?? $crawler->filter('#' . $for . ' input')->first()->attr('name');
        self::assertNotNull($name, $label);

        return preg_replace('/\[\]$/', '', $name);
    }

    private function tick(\Symfony\Component\DomCrawler\Form $form, string $legend, string $choice): void
    {
        $name = $this->field($form, $legend);
        foreach ($form->all() as $field) {
            if ($field instanceof ChoiceFormField && str_starts_with($field->getName(), $name)
                && in_array($choice, $field->availableOptionValues(), true)) {
                $field->tick();

                return;
            }
        }
        self::fail("No box $choice for $legend");
    }
}
