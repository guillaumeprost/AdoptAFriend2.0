import { Controller } from '@hotwired/stimulus';

/*
 * Heart button on animal cards. The card itself is a link, so the click must not
 * reach it: toggle the favorite in the background and update the button.
 * Visitors who are not logged in (no url value) are sent to the login page.
 */
export default class extends Controller {
    static values = {
        url: String,
        token: String,
        loginUrl: String,
        active: Boolean,
    };

    async toggle(event) {
        event.preventDefault();
        event.stopPropagation();

        if (!this.hasUrlValue || !this.urlValue) {
            window.location.href = this.loginUrlValue;
            return;
        }

        this.element.disabled = true;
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
        } finally {
            this.element.disabled = false;
        }
    }

    activeValueChanged() {
        this.element.classList.toggle('aaf-petcard__fav--active', this.activeValue);
        this.element.setAttribute('aria-pressed', this.activeValue ? 'true' : 'false');
        this.element.setAttribute('aria-label', this.activeValue ? 'Retirer des favoris' : 'Ajouter aux favoris');
    }
}
