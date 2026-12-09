import { Controller } from '@hotwired/stimulus';

/*
 * Question list of an association's form editor (#35): add from the prototype,
 * remove, move up / down. Positions are written to each question's hidden
 * "position" field, which the server sorts by.
 */
export default class extends Controller {
    static targets = ['list', 'field', 'position', 'number', 'options'];
    static values = { prototype: String, index: Number };

    connect() {
        this.refresh();
    }

    add() {
        const html = this.prototypeValue.replace(/__name__/g, String(this.indexValue));
        this.indexValue++;
        this.listTarget.insertAdjacentHTML('beforeend', html);
        this.refresh();
        this.fieldTargets[this.fieldTargets.length - 1].querySelector('input[type="text"]')?.focus();
    }

    remove(event) {
        event.currentTarget.closest('[data-form-builder-target="field"]').remove();
        this.refresh();
    }

    up(event) {
        const field = event.currentTarget.closest('[data-form-builder-target="field"]');
        if (field.previousElementSibling) field.parentNode.insertBefore(field, field.previousElementSibling);
        this.refresh();
        event.currentTarget.focus();
    }

    down(event) {
        const field = event.currentTarget.closest('[data-form-builder-target="field"]');
        if (field.nextElementSibling) field.parentNode.insertBefore(field.nextElementSibling, field);
        this.refresh();
        event.currentTarget.focus();
    }

    typeChanged() {
        this.refresh();
    }

    /** Numbers, positions, and the "choices" box only for list questions. */
    refresh() {
        this.fieldTargets.forEach((field, i) => {
            const position = field.querySelector('[data-form-builder-target="position"]');
            if (position) position.value = String(i);
            const number = field.querySelector('[data-form-builder-target="number"]');
            if (number) number.textContent = String(i + 1);
            const type = field.querySelector('select')?.value;
            const options = field.querySelector('[data-form-builder-target="options"]');
            if (options) options.hidden = !['choice', 'multiple'].includes(type);
        });
    }
}
