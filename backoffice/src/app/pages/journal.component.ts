import { Component, OnInit, inject, signal } from '@angular/core';
import { DatePipe, JsonPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { DECALAGE_FUSEAU, debutJourLocal } from '../core/fuseau';
import { EntreeJournal } from '../core/models';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';

const ENTITES: Record<string, string> = {
  Bareme: 'Barème', BaremeVersion: 'Version de barème', Lieu: 'Lieu', Oeuvre: 'Œuvre', AyantDroit: 'Ayant droit', CleRepartition: 'Clé de répartition',
  AvisRedevance: 'Avis', Paiement: 'Paiement', Repartition: 'Répartition', Reglage: 'Réglage', User: 'Utilisateur', Appareil: 'Appareil',
};

const ACTIONS: Record<EntreeJournal['action'], { libelle: string; classe: string }> = {
  creation: { libelle: 'Création', classe: 'bg-green-lt' },
  modification: { libelle: 'Modification', classe: 'bg-primary-lt' },
  suppression: { libelle: 'Suppression', classe: 'bg-red-lt' },
};

/** Journal d'audit : qui a créé, modifié ou supprimé quoi, avec les valeurs avant / après (administrateur). */
@Component({
  selector: 'lr-journal',
  standalone: true,
  imports: [FormsModule, DatePipe, JsonPipe, PaginationComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="page-pretitle">Administration</div>
        <h2 class="page-title">Journal d'audit</h2>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2">
              <div class="col-md-3">
                <select class="form-select" [(ngModel)]="entite" (ngModelChange)="filtrer()" aria-label="Type de donnée">
                  <option [ngValue]="null">Toutes les données</option>
                  @for (e of entites; track e[0]) { <option [ngValue]="e[0]">{{ e[1] }}</option> }
                </select>
              </div>
              <div class="col-md-2">
                <select class="form-select" [(ngModel)]="action" (ngModelChange)="filtrer()" aria-label="Action">
                  <option [ngValue]="null">Toutes les actions</option>
                  @for (a of actions; track a[0]) { <option [ngValue]="a[0]">{{ a[1].libelle }}</option> }
                </select>
              </div>
              <div class="col-md-3"><input class="form-control" placeholder="Utilisateur…" [(ngModel)]="utilisateur" (input)="rechercher()" aria-label="Utilisateur" /></div>
              <div class="col-md-2"><input type="date" class="form-control" [(ngModel)]="du" (change)="filtrer()" aria-label="Du" /></div>
              <div class="col-md-2"><input type="date" class="form-control" [(ngModel)]="au" (change)="filtrer()" aria-label="Au" /></div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Donnée</th><th>Changements</th></tr></thead>
              <tbody>
                @for (j of liste(); track j.id) {
                  <tr class="align-top">
                    <td class="text-nowrap">{{ j.date | date: 'dd/MM/yyyy HH:mm:ss' : fuseau }}</td>
                    <td class="text-nowrap">{{ j.utilisateur }}</td>
                    <td><span class="badge {{ actionInfo(j).classe }}">{{ actionInfo(j).libelle }}</span></td>
                    <td><div class="fw-medium">{{ entiteLibelle(j.entite) }} {{ j.entiteId ? '#' + j.entiteId : '' }}</div><div class="text-secondary small">{{ j.libelle }}</div></td>
                    <td class="small">
                      @for (c of changements(j); track c[0]; let n = $index) {
                        @if (n < 6 || ouverts.has(j.id)) {
                          <div class="lr-chgt"><span class="text-secondary">{{ c[0] }}</span> :
                            @if (j.action === 'modification') { <del class="text-danger">{{ valeur(c[1][0]) }}</del> → }
                            <span>{{ valeur(c[1][1]) }}</span>
                          </div>
                        }
                      } @empty { <span class="text-secondary">—</span> }
                      @if (changements(j).length > 6) {
                        <a href="#" (click)="$event.preventDefault(); basculer(j.id)">{{ ouverts.has(j.id) ? 'Réduire' : '+ ' + (changements(j).length - 6) + ' champ(s)' }}</a>
                      }
                    </td>
                  </tr>
                } @empty {
                  @if (!chargement()) { <tr><td colspan="5"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-history icon"></i></div><p class="empty-title">Aucune entrée</p></div></td></tr> }
                }
              </tbody>
            </table>
          </div>
          <lr-pagination [total]="total()" [page]="page" [taille]="taille" (changement)="paginer($event)" />
        </div>
      </div>
    </div>
  `,
  styles: `.lr-chgt { max-width: 34rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }`,
  providers: [JsonPipe],
})
export class JournalComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  private readonly json = inject(JsonPipe);
  readonly fuseau = DECALAGE_FUSEAU;
  readonly entites = Object.entries(ENTITES);
  readonly actions = Object.entries(ACTIONS);
  readonly liste = signal<EntreeJournal[]>([]);
  readonly total = signal(0);
  readonly chargement = signal(false);
  readonly ouverts = new Set<string>();
  entite: string | null = null;
  action: string | null = null;
  utilisateur = '';
  du = '';
  au = '';
  page = 0;
  taille = 30;
  private minuteur?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    this.charger();
  }

  entiteLibelle(e: string): string {
    return ENTITES[e] ?? e;
  }

  actionInfo(j: EntreeJournal) {
    return ACTIONS[j.action];
  }

  changements(j: EntreeJournal): [string, [unknown, unknown]][] {
    return Object.entries(j.changements ?? {});
  }

  valeur(v: unknown): string {
    if (v === null || v === undefined || v === '') return '∅';
    if (typeof v === 'boolean') return v ? 'oui' : 'non';
    if (typeof v === 'object') return this.json.transform(v);
    return String(v);
  }

  basculer(id: string): void {
    if (this.ouverts.has(id)) this.ouverts.delete(id);
    else this.ouverts.add(id);
  }

  rechercher(): void {
    clearTimeout(this.minuteur);
    this.minuteur = setTimeout(() => this.filtrer(), 300);
  }

  filtrer(): void {
    this.page = 0;
    this.charger();
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    try {
      const p = await this.api.liste<EntreeJournal>('journal', {
        page: this.page + 1, itemsPerPage: this.taille, entite: this.entite, action: this.action, utilisateur: this.utilisateur,
        'date[after]': this.du ? debutJourLocal(this.du) : null, 'date[strictly_before]': this.au ? debutJourLocal(this.au, 1) : null,
      });
      this.liste.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }
}
