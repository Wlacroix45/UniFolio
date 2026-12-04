import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['lien', 'section', 'lightbox', 'image'];

    connect() {
        this.ajuster = this.ajuster.bind(this);

        window.addEventListener('scroll', this.ajuster, {passive: true});
        window.addEventListener('resize', this.ajuster);
        this.ajuster();
    }

    disconnect() {
        window.removeEventListener('scroll', this.ajuster);
        window.removeEventListener('resize', this.ajuster);
        clearTimeout(this.minuteur);
    }

    activer(id) {
        this.lienTargets.forEach((lien) => {
            const actif = lien.getAttribute('href') === `#${id}`;
            lien.classList.toggle('is-actif', actif);
            actif ? lien.setAttribute('aria-current', 'true') : lien.removeAttribute('aria-current');
        });
    }

    naviguer(event) {
        event.preventDefault();
        const id = event.currentTarget.getAttribute('href').slice(1);
        this.defiler(document.getElementById(id));
        this.activer(id);
    }

    aller(event) {
        const cible = document.getElementById(event.params.cible);
        if (!cible) {
            return;
        }
        this.defiler(cible);
        cible.classList.add('is-cible');
        clearTimeout(this.minuteur);
        this.minuteur = setTimeout(() => cible.classList.remove('is-cible'), 1800);
    }

    defiler(element) {
        const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        element?.scrollIntoView({behavior: reduit ? 'auto' : 'smooth', block: 'start'});
    }

    agrandir(event) {
        this.imageTarget.src = event.params.src;
        this.imageTarget.alt = event.params.alt || '';
        this.lightboxTarget.showModal();
    }

    fermer(event) {
        if (event.target === this.imageTarget) {
            return;
        }
        this.lightboxTarget.close();
    }

    ajuster() {
        const haut = Math.max(0, this.element.getBoundingClientRect().top);
        this.element.style.setProperty('--ev-haut', `${haut}px`);

        const actives = this.sectionTargets.filter((s) => s.getBoundingClientRect().top <= 140);
        const actif = actives.length ? actives[actives.length - 1] : this.sectionTargets[0];
        if (actif) {
            this.activer(actif.id);
        }
    }
}
