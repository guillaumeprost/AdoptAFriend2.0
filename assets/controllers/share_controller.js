import { Controller } from '@hotwired/stimulus';

/*
 * Share buttons (#77). The links work without JavaScript; this adds the native
 * share sheet where the browser has one (mobile mostly) and "Copier le lien".
 */
export default class extends Controller {
    static targets = ['native', 'copy', 'copyLabel', 'status'];
    static values = { url: String, text: String, title: String };

    connect() {
        if (navigator.share && this.hasNativeTarget) {
            this.nativeTarget.hidden = false;
        }
    }

    async native() {
        try {
            await navigator.share({ title: this.titleValue, text: this.textValue, url: this.urlValue });
        } catch (error) {
            // Cancelled by the visitor: nothing to do.
        }
    }

    async copy() {
        let copied = false;
        try {
            await navigator.clipboard.writeText(this.urlValue);
            copied = true;
        } catch (error) {
            // Older browsers / insecure contexts: fall back on a selected textarea.
            const area = document.createElement('textarea');
            area.value = this.urlValue;
            area.setAttribute('readonly', '');
            area.style.position = 'absolute';
            area.style.left = '-9999px';
            document.body.appendChild(area);
            area.select();
            copied = document.execCommand('copy');
            area.remove();
        }
        const message = copied ? 'Lien copié !' : 'Copie impossible : copie l\'adresse de la page.';
        this.statusTarget.textContent = message;
        if (this.hasCopyLabelTarget) {
            this.copyLabelTarget.textContent = copied ? 'Lien copié !' : 'Copier le lien';
            clearTimeout(this.reset);
            this.reset = setTimeout(() => { this.copyLabelTarget.textContent = 'Copier le lien'; }, 2500);
        }
    }
}
