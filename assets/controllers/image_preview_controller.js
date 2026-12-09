import { Controller } from '@hotwired/stimulus';

/*
 * Thumbnails of the images chosen in a file input, before they are sent:
 *   <div data-controller="image-preview" data-action="change->image-preview#show">
 *       <input type="file" …>
 *       <div data-image-preview-target="preview"></div>
 *   </div>
 * The "replaces" target (optional) is the current image, dimmed once a new one is chosen.
 */
export default class extends Controller {
    static targets = ['preview', 'replaces'];

    disconnect() {
        this.revoke();
    }

    show(event) {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file') {
            return;
        }
        this.revoke();
        this.previewTarget.replaceChildren();
        const files = [...(input.files || [])].filter((file) => file.type.startsWith('image/'));
        for (const file of files) {
            const url = URL.createObjectURL(file);
            this.urls.push(url);
            const figure = document.createElement('figure');
            figure.className = 'aaf-upload-preview__item';
            const img = document.createElement('img');
            img.src = url;
            img.alt = `Aperçu : ${file.name}`;
            const caption = document.createElement('figcaption');
            caption.textContent = 'Nouveau';
            figure.append(img, caption);
            this.previewTarget.append(figure);
        }
        if (this.hasReplacesTarget) {
            this.replacesTarget.classList.toggle('aaf-upload-preview--replaced', files.length > 0);
        }
    }

    revoke() {
        (this.urls || []).forEach((url) => URL.revokeObjectURL(url));
        this.urls = [];
    }
}
