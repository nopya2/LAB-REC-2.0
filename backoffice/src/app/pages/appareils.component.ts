import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService, iri } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { messageErreur } from '../core/auth.interceptor';
import { Appareil, Lieu } from '../core/models';
import { DONNEES_DIALOGUE, Dialogue, DialogueRef, EnteteDialogueComponent } from '../ui/dialogue';
import { Toasts } from '../ui/toasts';

@Component({
  selector: 'lr-appareil-dialog',
  standalone: true,
  imports: [FormsModule, EnteteDialogueComponent],
  template: `
    <lr-entete-dialogue [titre]="'Appareil ' + (data.appareil.nom ?? data.appareil.modele ?? data.appareil.identifiant.slice(0, 8))" />
    <div class="modal-body">
      <div class="mb-3">
        <label class="form-label" for="a-nom">Nom</label>
        <input id="a-nom" class="form-control" [(ngModel)]="nom" placeholder="ex. Téléphone 3 — équipe Louis" />
      </div>
      <div class="mb-3">
        <label class="form-label" for="a-lieu">Lieu affecté</label>
        <select id="a-lieu" class="form-select" [(ngModel)]="lieuId">
          <option [ngValue]="null">Aucun</option>
          @for (l of data.lieux; track l.id) { <option [ngValue]="l.id">{{ l.nom }}</option> }
        </select>
        <div class="form-hint">Mis à jour automatiquement par le lieu choisi dans l'appli.</div>
      </div>
      <label class="form-check form-switch">
        <input class="form-check-input" type="checkbox" [(ngModel)]="actif" />
        <span class="form-check-label">Autorisé — désactivé, ses envois sont refusés</span>
      </label>
      @if (erreur()) { <div class="alert alert-danger mt-3 mb-0">{{ erreur() }}</div> }
    </div>
    <div class="modal-footer">
      <button type="button" class="btn me-auto" (click)="ref.fermer()">Annuler</button>
      <button type="button" class="btn btn-primary" (click)="enregistrer()">Enregistrer</button>
    </div>
  `,
})
export class AppareilDialogComponent {
  readonly data = inject(DONNEES_DIALOGUE) as { appareil: Appareil; lieux: Lieu[] };
  readonly ref = inject(DialogueRef<boolean>);
  private readonly api = inject(ApiService);
  readonly erreur = signal<string | null>(null);
  nom = this.data.appareil.nom ?? '';
  lieuId: number | null = this.data.appareil.lieu?.id ?? null;
  actif = this.data.appareil.actif;

  async enregistrer(): Promise<void> {
    try {
      await this.api.modifier('appareils', this.data.appareil.id, { nom: this.nom || null, lieu: iri('lieux', this.lieuId), actif: this.actif });
      this.ref.fermer(true);
    } catch (e) {
      this.erreur.set(messageErreur(e));
    }
  }
}

@Component({
  selector: 'lr-appareils',
  standalone: true,
  imports: [DatePipe],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Téléphones d'écoute</div>
            <h2 class="page-title">Appareils</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn" (click)="charger()"><i class="ti ti-refresh icon"></i>Actualiser</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-header">
            <p class="card-subtitle m-0"><i class="ti ti-info-circle me-1"></i>Un téléphone apparaît ici dès son premier envoi d'empreintes depuis l'appli LAB REC.</p>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Appareil</th><th>Modèle / appli</th><th>Lieu</th><th>Dernier contact</th><th>Dernière position</th><th>État</th><th></th></tr></thead>
              <tbody>
                @for (a of appareils(); track a.id) {
                  <tr>
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="avatar avatar-sm me-2 bg-azure-lt"><i class="ti ti-device-mobile icon"></i></span>
                        <div>
                          <div class="fw-medium">{{ a.nom ?? a.modele ?? 'Sans nom' }}</div>
                          <div class="text-secondary small text-truncate" style="max-width: 14rem" [title]="a.identifiant">{{ a.identifiant }}</div>
                        </div>
                      </div>
                    </td>
                    <td>{{ a.modele ?? '—' }}<div class="text-secondary small">v{{ a.versionAppli ?? '?' }}</div></td>
                    <td>{{ a.lieu?.nom ?? '—' }}</td>
                    <td>
                      @if (a.dernierContact) {
                        @if (enLigne(a)) {
                          <span class="badge bg-green-lt"><span class="status-dot status-dot-animated status-green me-1"></span>En écoute</span>
                        } @else {
                          <span class="badge bg-secondary-lt">Silencieux</span>
                        }
                        <div class="text-secondary small mt-1">{{ a.dernierContact | date: 'dd/MM/yyyy HH:mm' }}</div>
                      } @else { — }
                    </td>
                    <td class="text-secondary small">{{ a.derniereLatitude != null ? a.derniereLatitude.toFixed(5) + ', ' + a.derniereLongitude!.toFixed(5) : '—' }}</td>
                    <td>
                      @if (a.actif) { <span class="badge bg-green-lt">Autorisé</span> } @else { <span class="badge bg-red-lt">Désactivé</span> }
                    </td>
                    <td class="actions">
                      @if (auth.estAdmin()) {
                        <div class="btn-list flex-nowrap justify-content-end">
                          <button class="btn btn-icon btn-ghost-secondary" (click)="ouvrir(a)" title="Modifier" aria-label="Modifier"><i class="ti ti-edit icon"></i></button>
                          <button class="btn btn-icon btn-ghost-danger" (click)="supprimer(a)" title="Supprimer" aria-label="Supprimer"><i class="ti ti-trash icon"></i></button>
                        </div>
                      }
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="7"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-device-mobile-off icon"></i></div><p class="empty-title">Aucun appareil pour l'instant</p></div></td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  `,
})
export class AppareilsComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly dialogue = inject(Dialogue);
  private readonly toasts = inject(Toasts);
  readonly auth = inject(AuthService);
  readonly appareils = signal<Appareil[]>([]);
  readonly chargement = signal(false);
  private lieux: Lieu[] = [];

  ngOnInit(): void {
    this.charger();
    this.api.tout<Lieu>('lieux').then((l) => (this.lieux = l)).catch(() => undefined);
  }

  /** « En écoute » si le dernier envoi date de moins de 2 minutes. */
  enLigne(a: Appareil): boolean {
    return !!a.dernierContact && Date.now() - Date.parse(a.dernierContact) < 120_000;
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      this.appareils.set(await this.api.tout<Appareil>('appareils'));
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async ouvrir(a: Appareil): Promise<void> {
    if (await this.dialogue.ouvrir<boolean>(AppareilDialogComponent, { appareil: a, lieux: this.lieux })) {
      this.toasts.succes('Appareil modifié.');
      this.charger();
    }
  }

  async supprimer(a: Appareil): Promise<void> {
    const ok = await this.dialogue.confirmer('Supprimer cet appareil ?', 'Son journal de détections sera supprimé ; les diffusions déjà comptées sont conservées.');
    if (!ok) {
      return;
    }
    try {
      await this.api.supprimer('appareils', a.id);
      this.toasts.succes('Appareil supprimé.');
      this.charger();
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
