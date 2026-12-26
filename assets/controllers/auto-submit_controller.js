import {Controller} from '@hotwired/stimulus';

// Envoie le formulaire dès qu'un champ change (requestSubmit déclenche la validation et l'écouteur CSRF).
export default class extends Controller {
    submit() {
        this.element.requestSubmit();
    }
}
