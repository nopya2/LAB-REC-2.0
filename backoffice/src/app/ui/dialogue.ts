import {
  ApplicationRef, Component, ComponentRef, EnvironmentInjector, Injectable, InjectionToken, Injector, Type, createComponent, inject, input,
} from '@angular/core';
import { NavigationStart, Router } from '@angular/router';

/** Données passées à la fenêtre ouverte : `inject(DONNEES_DIALOGUE)`. */
export const DONNEES_DIALOGUE = new InjectionToken<unknown>('DONNEES_DIALOGUE');

/** Poignée de la fenêtre ouverte, injectable dans son composant : `inject(DialogueRef).fermer(resultat)`. */
export class DialogueRef<R = unknown> {
  constructor(private readonly cloture: (r?: R) => void) {}

  fermer(resultat?: R): void {
    this.cloture(resultat);
  }
}

export type TailleDialogue = 'sm' | 'md' | 'lg';

/**
 * Fenêtres modales Tabler (« .modal ») sans le JavaScript de Bootstrap : le composant fourni est
 * rendu dans `.modal-content` et doit poser son propre `.modal-header` / `.modal-body` / `.modal-footer`.
 * Échap, un clic hors de la fenêtre ou un changement de page la ferment sans résultat.
 */
@Injectable({ providedIn: 'root' })
export class Dialogue {
  private readonly appRef = inject(ApplicationRef);
  private readonly env = inject(EnvironmentInjector);
  /** Fenêtres ouvertes, fermées d'office au changement de page (dont le retour à la connexion quand la session expire). */
  private readonly ouvertes = new Set<() => void>();

  constructor() {
    inject(Router).events.subscribe((e) => {
      if (e instanceof NavigationStart) [...this.ouvertes].forEach((fermer) => fermer());
    });
  }

  ouvrir<R = unknown>(composant: Type<unknown>, donnees: unknown = null, taille: TailleDialogue = 'md'): Promise<R | undefined> {
    return new Promise((resoudre) => {
      const modale = document.createElement('div');
      modale.className = 'modal modal-blur fade show d-block';
      modale.tabIndex = -1;
      modale.setAttribute('role', 'dialog');
      modale.setAttribute('aria-modal', 'true');
      const fenetre = document.createElement('div');
      fenetre.className = `modal-dialog modal-dialog-centered modal-dialog-scrollable${taille === 'md' ? '' : ' modal-' + taille}`;
      // Le composant est rendu SUR .modal-content : ses .modal-header/.modal-body en sont les enfants directs.
      const contenu = document.createElement('div');
      contenu.className = 'modal-content';
      fenetre.appendChild(contenu);
      modale.appendChild(fenetre);
      const fond = document.createElement('div');
      fond.className = 'modal-backdrop fade show';

      let ref: ComponentRef<unknown> | undefined;
      let fermee = false;
      const fermer = (r?: R) => {
        if (fermee) return;
        fermee = true;
        this.ouvertes.delete(fermer);
        document.removeEventListener('keydown', echap);
        if (ref) {
          this.appRef.detachView(ref.hostView);
          ref.destroy();
        }
        modale.remove();
        fond.remove();
        if (!document.querySelector('.modal.show')) document.body.classList.remove('modal-open');
        resoudre(r);
      };
      const echap = (e: KeyboardEvent) => e.key === 'Escape' && !e.defaultPrevented && fermer();
      modale.addEventListener('mousedown', (e) => e.target === modale && fermer());
      document.addEventListener('keydown', echap);
      this.ouvertes.add(fermer);

      document.body.append(fond, modale);
      document.body.classList.add('modal-open');
      ref = createComponent(composant, {
        environmentInjector: this.env,
        hostElement: contenu,
        elementInjector: Injector.create({
          providers: [
            { provide: DONNEES_DIALOGUE, useValue: donnees },
            { provide: DialogueRef, useValue: new DialogueRef<R>(fermer) },
          ],
        }),
      });
      this.appRef.attachView(ref.hostView);
      setTimeout(() => modale.querySelector<HTMLElement>('input:not([type=hidden]), select, textarea')?.focus());
    });
  }

  /** Remplace window.confirm() par une fenêtre Tabler « danger ». */
  confirmer(titre: string, message: string, action = 'Supprimer'): Promise<boolean> {
    return this.ouvrir<boolean>(ConfirmationComponent, { titre, message, action }, 'sm').then((r) => r === true);
  }
}

@Component({
  selector: 'lr-confirmation',
  standalone: true,
  template: `
    <button type="button" class="btn-close" aria-label="Fermer" (click)="ref.fermer(false)"></button>
    <div class="modal-status bg-danger"></div>
    <div class="modal-body text-center py-4">
      <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg"></i>
      <h3>{{ d.titre }}</h3>
      <div class="text-secondary">{{ d.message }}</div>
    </div>
    <div class="modal-footer">
      <div class="w-100">
        <div class="row">
          <div class="col"><button class="btn w-100" (click)="ref.fermer(false)">Annuler</button></div>
          <div class="col"><button class="btn btn-danger w-100" (click)="ref.fermer(true)">{{ d.action }}</button></div>
        </div>
      </div>
    </div>
  `,
})
export class ConfirmationComponent {
  readonly ref = inject(DialogueRef<boolean>);
  readonly d = inject(DONNEES_DIALOGUE) as { titre: string; message: string; action: string };
}

/** En-tête standard d'une fenêtre : titre et bouton de fermeture. */
@Component({
  selector: 'lr-entete-dialogue',
  standalone: true,
  template: `
    <div class="modal-header">
      <h5 class="modal-title">{{ titre() }}</h5>
      <button type="button" class="btn-close" aria-label="Fermer" (click)="ref.fermer()"></button>
    </div>
  `,
  host: { class: 'd-contents' },
})
export class EnteteDialogueComponent {
  readonly titre = input.required<string>();
  readonly ref = inject(DialogueRef);
}
