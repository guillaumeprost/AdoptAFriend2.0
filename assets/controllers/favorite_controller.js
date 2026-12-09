import { Controller } from '@hotwired/stimulus';

/*
 * Heart buttons: on the animal cards and on an animal's page. The card itself is a
 * link, so the click must not reach it: toggle the favorite in the background and
 * update the button. The heart pops right away and the request follows; if it
 * fails, the button goes back to what the server says.
 * Visitors who are not logged in (no url value) are sent to the login page.
 *
 * On the animal's page the button sits in a form that still works without
 * JavaScript; its "label" target holds the text to switch.
 */
export default class extends Controller {
    static targets = ['label'];
    static values = {
        url: String,
        token: String,
        loginUrl: String,
        active: Boolean,
        addLabel: { type: String, default: 'Ajouter aux favoris' },
        removeLabel: { type: String, default: 'Retirer des favoris' },
    };

    async toggle(event) {
        event.preventDefault();
        event.stopPropagation();

        if (!this.hasUrlValue || !this.urlValue) {
            window.location.href = this.loginUrlValue;
            return;
        }
        if (this.pending) {
            return;
        }

        const wanted = !this.activeValue;
        this.activeValue = wanted;
        this.animate(wanted);

        this.pending = true;
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams({ _token: this.tokenValue }),
            });
            const isJson = (response.headers.get('content-type') || '').includes('application/json');
            if (!response.ok || !isJson) {
                // Session expired: the firewall answered with the login page.
                window.location.href = this.loginUrlValue;
                return;
            }
            this.activeValue = (await response.json()).favorite;
        } catch {
            this.activeValue = !wanted;
        } finally {
            this.pending = false;
        }
    }

    animate(added) {
        const element = this.element.tagName === 'FORM' ? this.element.querySelector('button') : this.element;
        element.classList.remove('aaf-fav--pop', 'aaf-fav--unpop');
        // Restart the animation when clicked again before it ended.
        void element.offsetWidth;
        element.classList.add(added ? 'aaf-fav--pop' : 'aaf-fav--unpop');
        element.addEventListener('animationend', () => element.classList.remove('aaf-fav--pop', 'aaf-fav--unpop'), { once: true });
    }

    activeValueChanged() {
        const button = this.element.tagName === 'FORM' ? this.element.querySelector('button') : this.element;
        const label = this.activeValue ? this.removeLabelValue : this.addLabelValue;
        button.classList.toggle('aaf-petcard__fav--active', this.activeValue);
        button.classList.toggle('aaf-fav--active', this.activeValue);
        button.setAttribute('aria-pressed', this.activeValue ? 'true' : 'false');
        if (this.hasLabelTarget) {
            this.labelTarget.textContent = label;
        } else {
            button.setAttribute('aria-label', label);
        }
    }
}
