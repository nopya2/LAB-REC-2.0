import { Component, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { STATUTS_AVIS } from '../../core/format';
import { StatutAvis } from '../../core/models';
import { DONNEES_DIALOGUE, DialogueRef, EnteteDialogueComponent } from '../../ui/dialogue';

/** Pastille de statut d'un avis (icône + libellé : jamais la couleur seule). */
@Component({
  selector: 'lr-statut-avis',
  standalone: true,
  template: `<span class="badge {{ info().classe }}"><i class="ti {{ info().icone }} me-1"></i>{{ info().libelle }}</span>`,
})
export class StatutAvisComponent {
  readonly statut = input.required<StatutAvis>();
  info() {
    return STATUTS_AVIS[this.statut()] ?? STATUTS_AVIS.emis;
  }
}

/** Demande d'un motif obligatoire (annulation d'un avis ou d'un paiement). Renvoie le motif, ou undefined. */
@Component({
  selector: 'lr-motif-dialog',
  standalone: true,
  imports: [FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="d.titre" />
    <div class="modal-status bg-danger"></div>
    <div class="modal-body">
      <p class="text-secondary">{{ d.message }}</p>
      <label class="form-label required" for="motif">Motif</label>
      <textarea id="motif" class="form-control" rows="3" [(ngModel)]="motif" [placeholder]="d.exemple ?? ''"></textarea>
      <div class="form-hint">Conservé dans l'historique et le journal d'audit.</div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Retour</button>
      <button type="button" class="btn btn-danger" [disabled]="!motif.trim()" (click)="ref.fermer(motif.trim())">{{ d.action }}</button>
    </div>
  `,
})
export class MotifDialogComponent {
  readonly d = inject(DONNEES_DIALOGUE) as { titre: string; message: string; action: string; exemple?: string };
  readonly ref = inject(DialogueRef<string>);
  motif = '';
}

/** Indicateur de chargement en haut de carte. */
@Component({
  selector: 'lr-chargement',
  standalone: true,
  template: `@if (actif()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }`,
})
export class ChargementComponent {
  readonly actif = input(false);
}

/** Petit état asynchrone réutilisable. */
export function etat<T>(initial: T) {
  return signal<T>(initial);
}
