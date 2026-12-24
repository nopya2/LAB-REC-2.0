import { Component, ElementRef, effect, inject, input, output } from '@angular/core';

/**
 * Erreur d'un formulaire, toujours visible.
 * Dans un dialogue, se place entre `.modal-body` et `.modal-footer` : hors de la zone qui défile,
 * juste au-dessus du bouton qu'on vient de cliquer. Sur une page, défile jusqu'à l'erreur quand elle apparaît.
 */
@Component({
  selector: 'lr-erreur-formulaire',
  standalone: true,
  host: { '[class.lr-erreur-dialogue]': 'dialogue()', '[hidden]': '!message()' },
  template: `
    @if (message()) {
      <div class="alert alert-danger alert-dismissible d-flex align-items-start m-0" role="alert" aria-live="assertive">
        <i class="ti ti-alert-triangle me-2 mt-1 flex-shrink-0"></i>
        <div class="flex-fill">
          @for (ligne of lignes(); track $index) {
            <div>{{ ligne }}</div>
          }
        </div>
        <button type="button" class="btn-close" aria-label="Fermer le message" (click)="fermer.emit()"></button>
      </div>
    }
  `,
})
export class ErreurFormulaireComponent {
  readonly message = input<string | null>(null);
  /** Vrai dans un dialogue (bandeau collé au pied), faux sur une page. */
  readonly dialogue = input(true);
  readonly fermer = output<void>();

  private readonly hote = inject(ElementRef<HTMLElement>);

  constructor() {
    effect(() => {
      if (this.message()) {
        // Après le rendu : rend l'erreur visible si elle est hors de l'écran (formulaires de page).
        setTimeout(() => this.hote.nativeElement.scrollIntoView?.({ behavior: 'smooth', block: 'nearest' }));
      }
    });
  }

  /** Plusieurs erreurs de validation (séparées par « · ») : une par ligne. */
  lignes(): string[] {
    return (this.message() ?? '').split(' · ').filter((l) => l.trim() !== '');
  }
}
