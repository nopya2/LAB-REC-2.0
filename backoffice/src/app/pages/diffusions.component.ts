import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, PercentPipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { debutJourLocal, jourLocal } from '../core/fuseau';
import { Appareil, Diffusion, Lieu, ORIGINES, Oeuvre, Origine, TYPES_LIEU } from '../core/models';
import { Referentiels } from '../core/referentiels.service';
import { Page, PaginationComponent } from '../ui/pagination.component';
import { Toasts } from '../ui/toasts';
import { ChoixRechercheComponent, Option, optionsLieux, optionsOeuvres } from '../ui/choix-recherche.component';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';

/** Journal des diffusions comptées (une ligne = un passage d'un titre dans un lieu). */
@Component({
  selector: 'lr-diffusions',
  standalone: true,
  imports: [DatePipe, PercentPipe, FormsModule, PaginationComponent, ChoixRechercheComponent, RouterLink],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Journal</div>
            <h2 class="page-title">Diffusions</h2>
          </div>
          <div class="col-auto ms-auto">
            <button class="btn" (click)="exporter()" title="Diffusions comptées correspondant aux filtres"><i class="ti ti-download icon"></i>Export CSV</button>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card">
          <div class="card-body border-bottom py-3">
            <div class="row g-2 align-items-end">
              <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="d-du">Du</label>
                <input id="d-du" type="date" class="form-control" [(ngModel)]="du" (change)="periodeRapide = null; recharger()" />
              </div>
              <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="d-au">Au</label>
                <input id="d-au" type="date" class="form-control" [(ngModel)]="au" (change)="periodeRapide = null; recharger()" />
              </div>
              <div class="col-md-auto">
                <div class="btn-group w-100" role="group" aria-label="Période rapide">
                  @for (p of periodes; track p[0]) {
                    <button type="button" class="btn" [class.active]="periodeRapide === p[0]" [attr.aria-pressed]="periodeRapide === p[0]" (click)="choisirPeriode(p[0])">{{ p[1] }}</button>
                  }
                </div>
              </div>
              <div class="col-md">
                <label class="form-label small mb-1" for="d-lieu">Lieu</label>
                <lr-choix-recherche inputId="d-lieu" [options]="optionsLieux()" tous="Tous les lieux" placeholder="Nom, type ou ville…" [(ngModel)]="lieu" (ngModelChange)="recharger()" />
              </div>
              <div class="col-md">
                <label class="form-label small mb-1" for="d-oeuvre">Œuvre</label>
                <lr-choix-recherche inputId="d-oeuvre" [options]="optionsOeuvres()" tous="Toutes les œuvres" placeholder="Titre, artiste ou ISRC…" [(ngModel)]="oeuvre" (ngModelChange)="recharger()" />
              </div>
            </div>
            @if (avances) {
              <div class="row g-2 mt-1">
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-artiste">Artiste</label>
                  <input id="d-artiste" class="form-control" [(ngModel)]="artiste" (input)="rechercher()" placeholder="Nom de l'artiste…" />
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-origine">Origine de l'œuvre</label>
                  <select id="d-origine" class="form-select" [(ngModel)]="origine" (ngModelChange)="recharger()">
                    <option [ngValue]="null">Toutes</option>
                    @for (o of origines; track o[0]) { <option [ngValue]="o[0]">{{ o[1] }}</option> }
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-genre">Genre</label>
                  <select id="d-genre" class="form-select" [(ngModel)]="genre" (ngModelChange)="recharger()">
                    <option [ngValue]="null">Tous</option>
                    @for (g of referentiels.options('genre_musical', genre); track g.code) { <option [ngValue]="g.code">{{ g.libelle }}</option> }
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-type">Type de lieu</label>
                  <select id="d-type" class="form-select" [(ngModel)]="typeLieu" (ngModelChange)="recharger()">
                    <option [ngValue]="null">Tous</option>
                    @for (t of types; track t[0]) { <option [ngValue]="t[0]">{{ t[1] }}</option> }
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-ville">Ville</label>
                  <input id="d-ville" class="form-control" [(ngModel)]="ville" (input)="rechercher()" placeholder="Libreville…" list="d-villes" />
                  <datalist id="d-villes">@for (v of villes(); track v) { <option [value]="v"></option> }</datalist>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-appareil">Téléphone</label>
                  <lr-choix-recherche inputId="d-appareil" [options]="optionsAppareils()" tous="Tous" placeholder="Nom ou modèle…" [(ngModel)]="appareil" (ngModelChange)="recharger()" />
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-confiance">Confiance minimale</label>
                  <select id="d-confiance" class="form-select" [(ngModel)]="confianceMin" (ngModelChange)="recharger()">
                    <option [ngValue]="null">Toutes</option>
                    <option [ngValue]="0.5">50 % et plus</option>
                    <option [ngValue]="0.8">80 % et plus</option>
                    <option [ngValue]="0.95">95 % et plus</option>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small mb-1" for="d-duree">Durée minimale</label>
                  <select id="d-duree" class="form-select" [(ngModel)]="dureeMin" (ngModelChange)="recharger()">
                    <option [ngValue]="null">Toutes</option>
                    <option [ngValue]="30">30 s</option>
                    <option [ngValue]="60">1 min</option>
                    <option [ngValue]="180">3 min</option>
                  </select>
                </div>
              </div>
            }
            <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
              <button type="button" class="btn btn-link btn-sm px-0" (click)="avances = !avances" [attr.aria-expanded]="avances">
                <i class="ti me-1" [class.ti-adjustments-horizontal]="!avances" [class.ti-chevron-up]="avances"></i>{{ avances ? 'Moins de filtres' : 'Plus de filtres' }}
                @if (!avances && nbAvances()) { <span class="badge bg-primary-lt ms-1">{{ nbAvances() }}</span> }
              </button>
              <label class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" [(ngModel)]="compteesSeulement" (ngModelChange)="recharger()" />
                <span class="form-check-label">Comptées seulement <span class="text-secondary">(au moins {{ detectionsMin() }} détections)</span></span>
              </label>
              <span class="text-secondary small ms-auto">{{ total() }} diffusion(s)</span>
              @if (nbFiltres()) {
                <button type="button" class="btn btn-sm" (click)="reinitialiser()"><i class="ti ti-filter-off me-1"></i>Effacer les filtres ({{ nbFiltres() }})</button>
              }
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
          <div class="table-responsive">
            <table class="table table-vcenter card-table">
              <thead>
                <tr>
                  @for (c of colonnes; track c.libelle) {
                    <th [class.text-end]="c.droite" [attr.aria-sort]="c.champ && tri === c.champ ? (sens === 'asc' ? 'ascending' : 'descending') : null">
                      @if (c.champ) {
                        <button type="button" class="table-sort" [class.asc]="tri === c.champ && sens === 'asc'" [class.desc]="tri === c.champ && sens === 'desc'" (click)="trier(c.champ)">{{ c.libelle }}</button>
                      } @else { {{ c.libelle }} }
                    </th>
                  }
                </tr>
              </thead>
              <tbody>
                @for (d of diffusions(); track d.id) {
                  <tr>
                    <td>{{ d.debut | date: 'dd/MM/yyyy' }}<div class="text-secondary small">{{ d.debut | date: 'HH:mm:ss' }} → {{ d.fin | date: 'HH:mm:ss' }}</div></td>
                    <td><a class="fw-medium" [routerLink]="['/oeuvres', d.oeuvre.id]">{{ d.oeuvre.titre }}</a><div class="text-secondary small">{{ d.oeuvre.artiste }}{{ d.oeuvre.isrc ? ' · ' + d.oeuvre.isrc : '' }}</div></td>
                    <td><a [routerLink]="['/lieux', d.lieu.id]">{{ d.lieu.nom }}</a><div class="text-secondary small">{{ type(d.lieu.type) }}{{ d.lieu.ville ? ' · ' + d.lieu.ville : '' }}</div></td>
                    <td class="text-secondary">{{ duree(d.dureeSecondes) }}</td>
                    <td class="text-end">
                      {{ d.nbDetections }}
                      @if (d.nbDetections < detectionsMin()) { <span class="badge bg-secondary-lt ms-1" title="Non comptée dans les statistiques (une seule détection)">isolée</span> }
                    </td>
                    <td>
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress progress-sm w-50"><div class="progress-bar" [class.bg-green]="d.scoreConfiance >= 0.8" [class.bg-yellow]="d.scoreConfiance < 0.8" [style.width.%]="d.scoreConfiance * 100"></div></div>
                        <span>{{ d.scoreConfiance | percent: '1.0-0' }}</span>
                      </div>
                      <div class="text-secondary small">score max {{ d.scoreMax }}</div>
                    </td>
                    <td class="text-secondary small">{{ d.appareil?.nom ?? d.appareil?.identifiant?.slice(0, 8) ?? '—' }}</td>
                  </tr>
                } @empty {
                  @if (!chargement()) {
                    <tr><td colspan="7"><div class="empty py-4"><div class="empty-icon"><i class="ti ti-playlist icon"></i></div><p class="empty-title">Aucune diffusion pour ces filtres</p></div></td></tr>
                  }
                }
              </tbody>
            </table>
          </div>
          <lr-pagination [total]="total()" [page]="page" [taille]="taille" [tailles]="[30, 100, 250]" (changement)="paginer($event)" />
        </div>
        <p class="text-secondary small mt-3">
          <i class="ti ti-info-circle me-1"></i>Une diffusion vue sur une seule fenêtre de 12 s (« isolée ») n'entre pas dans les statistiques ni les rapports : voir Réglages.
        </p>
      </div>
    </div>
  `,
})
export class DiffusionsComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  readonly diffusions = signal<Diffusion[]>([]);
  readonly lieux = signal<Lieu[]>([]);
  readonly oeuvres = signal<Oeuvre[]>([]);
  readonly appareils = signal<Appareil[]>([]);
  readonly optionsLieux = computed(() => optionsLieux(this.lieux()));
  readonly optionsOeuvres = computed(() => optionsOeuvres(this.oeuvres()));
  readonly optionsAppareils = computed<Option[]>(() =>
    this.appareils().map((a) => ({ id: a.id, libelle: a.nom || a.modele || a.identifiant.slice(0, 8), detail: [a.modele, a.lieu?.nom].filter(Boolean).join(' · ') })),
  );
  readonly villes = computed(() => [...new Set(this.lieux().map((l) => l.ville).filter((v): v is string => !!v))].sort());
  readonly total = signal(0);
  readonly chargement = signal(false);
  /** Seuil de comptage (Réglages) : en dessous, une diffusion est « isolée » et n'entre pas dans les statistiques. */
  readonly detectionsMin = signal(2);
  readonly nbFiltres = signal(0);
  readonly nbAvances = signal(0);

  readonly types = Object.entries(TYPES_LIEU);
  readonly periodes: [string, string][] = [['jour', "Aujourd'hui"], ['7', '7 jours'], ['30', '30 jours'], ['tout', 'Tout']];
  readonly colonnes: { libelle: string; champ?: string; droite?: boolean }[] = [
    { libelle: 'Date (heure de Libreville)', champ: 'debut' },
    { libelle: 'Œuvre', champ: 'oeuvre.titre' },
    { libelle: 'Lieu', champ: 'lieu.nom' },
    { libelle: 'Durée captée', champ: 'dureeSecondes' },
    { libelle: 'Détections', champ: 'nbDetections', droite: true },
    { libelle: 'Confiance', champ: 'scoreConfiance' },
    { libelle: 'Appareil' },
  ];

  du = '';
  au = '';
  periodeRapide: string | null = 'tout';
  lieu: number | null = null;
  oeuvre: number | null = null;
  artiste = '';
  typeLieu: string | null = null;
  ville = '';
  appareil: number | null = null;
  confianceMin: number | null = null;
  dureeMin: number | null = null;
  origine: Origine | null = null;
  genre: string | null = null;
  readonly origines = Object.entries(ORIGINES) as [Origine, string][];
  readonly referentiels = inject(Referentiels);
  compteesSeulement = false;
  avances = false;
  tri = 'debut';
  sens: 'asc' | 'desc' = 'desc';
  page = 0;
  taille = 30;
  private minuterie?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    this.lireUrl();
    void this.referentiels.charger();
    this.api.tout<Lieu>('lieux').then((l) => this.lieux.set(l)).catch(() => undefined);
    this.api.tout<Oeuvre>('oeuvres').then((o) => this.oeuvres.set(o)).catch(() => undefined);
    this.api.tout<Appareil>('appareils').then((a) => this.appareils.set(a)).catch(() => undefined);
    this.api.reglages().then((r) => {
      const v = r.reglages.find((x) => x.cle === 'comptage.detections_min')?.valeur;
      if (typeof v === 'number' && v !== this.detectionsMin()) {
        this.detectionsMin.set(v);
        if (this.compteesSeulement) this.charger();
      }
    }).catch(() => undefined);
    this.charger();
  }

  /** Filtres repris de l'URL : liens partageables, et liens depuis la carte du tableau de bord. */
  private lireUrl(): void {
    const q = this.route.snapshot.queryParamMap;
    const nombre = (k: string) => (q.get(k) ? Number(q.get(k)) || null : null);
    this.du = q.get('du') ?? '';
    this.au = q.get('au') ?? '';
    this.periodeRapide = this.du || this.au ? null : 'tout';
    this.lieu = nombre('lieu');
    this.oeuvre = nombre('oeuvre');
    this.artiste = q.get('artiste') ?? '';
    this.typeLieu = q.get('type');
    this.ville = q.get('ville') ?? '';
    this.appareil = nombre('appareil');
    this.confianceMin = nombre('confianceMin');
    this.dureeMin = nombre('dureeMin');
    this.origine = (q.get('origine') as Origine | null) ?? null;
    this.genre = q.get('genre');
    this.compteesSeulement = q.get('comptees') === '1';
    const [tri, sens] = (q.get('tri') ?? 'debut:desc').split(':');
    if (this.colonnes.some((c) => c.champ === tri)) this.tri = tri;
    this.sens = sens === 'asc' ? 'asc' : 'desc';
    this.avances = !!(this.artiste || this.typeLieu || this.ville || this.appareil || this.confianceMin || this.dureeMin || this.origine || this.genre);
  }

  private criteres(): Record<string, string | number | null> {
    return {
      du: this.du || null, au: this.au || null, lieu: this.lieu, oeuvre: this.oeuvre,
      artiste: this.artiste.trim() || null, type: this.typeLieu, ville: this.ville.trim() || null, appareil: this.appareil,
      confianceMin: this.confianceMin, dureeMin: this.dureeMin, origine: this.origine, genre: this.genre,
    };
  }

  choisirPeriode(p: string): void {
    this.periodeRapide = p;
    const aujourdhui = jourLocal();
    const ilYa = (j: number) => jourLocal(new Date(Date.now() - j * 86400_000));
    this.au = p === 'tout' ? '' : aujourdhui;
    this.du = p === 'tout' ? '' : p === 'jour' ? aujourdhui : ilYa(Number(p) - 1);
    this.recharger();
  }

  trier(champ: string): void {
    if (this.tri === champ) this.sens = this.sens === 'asc' ? 'desc' : 'asc';
    else {
      this.tri = champ;
      // Textes : A→Z d'abord ; nombres et dates : les plus grands / récents d'abord.
      this.sens = champ === 'oeuvre.titre' || champ === 'lieu.nom' ? 'asc' : 'desc';
    }
    this.recharger();
  }

  reinitialiser(): void {
    this.du = this.au = this.artiste = this.ville = '';
    this.periodeRapide = 'tout';
    this.lieu = this.oeuvre = this.appareil = this.confianceMin = this.dureeMin = null;
    this.origine = this.genre = null;
    this.typeLieu = null;
    this.compteesSeulement = false;
    this.recharger();
  }

  /** Champs texte : on attend la fin de la frappe. */
  rechercher(): void {
    clearTimeout(this.minuterie);
    this.minuterie = setTimeout(() => this.recharger(), 300);
  }

  type(t: string): string {
    return TYPES_LIEU[t] ?? t;
  }

  duree(s: number): string {
    return `${Math.floor(s / 60)} min ${String(s % 60).padStart(2, '0')} s`;
  }

  recharger(): void {
    this.page = 0;
    this.charger();
  }

  paginer(p: Page): void {
    this.page = p.page;
    this.taille = p.taille;
    this.charger();
  }

  async charger(): Promise<void> {
    const c = this.criteres();
    const avances = [c['artiste'], c['type'], c['ville'], c['appareil'], c['confianceMin'], c['dureeMin'], c['origine'], c['genre']].filter((v) => v !== null).length;
    this.nbAvances.set(avances);
    this.nbFiltres.set(avances + [c['du'], c['au'], c['lieu'], c['oeuvre']].filter((v) => v !== null).length + (this.compteesSeulement ? 1 : 0));
    void this.router.navigate([], {
      relativeTo: this.route,
      replaceUrl: true,
      queryParams: { ...c, comptees: this.compteesSeulement ? 1 : null, tri: this.tri === 'debut' && this.sens === 'desc' ? null : `${this.tri}:${this.sens}` },
    });
    this.chargement.set(true);
    try {
      const p = await this.api.liste<Diffusion>('diffusions', {
        page: this.page + 1,
        itemsPerPage: this.taille,
        // Journées de Libreville, converties en instants UTC pour l'API.
        'debut[after]': this.du ? debutJourLocal(this.du) : '',
        'debut[strictly_before]': this.au ? debutJourLocal(this.au, 1) : '',
        lieu: this.lieu,
        oeuvre: this.oeuvre,
        'oeuvre.artiste': c['artiste'],
        'lieu.type': this.typeLieu,
        'oeuvre.origine': this.origine,
        'oeuvre.genre': this.genre,
        'lieu.ville': c['ville'],
        appareil: this.appareil,
        'scoreConfiance[gte]': this.confianceMin,
        'dureeSecondes[gte]': this.dureeMin,
        'nbDetections[gte]': this.compteesSeulement ? this.detectionsMin() : null,
        [`order[${this.tri}]`]: this.sens,
        // Ordre stable entre deux pages quand le tri principal a des ex æquo.
        ...(this.tri !== 'debut' ? { 'order[debut]': 'desc' } : {}),
      });
      this.diffusions.set(p.items);
      this.total.set(p.total);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  /** L'export ne contient que les diffusions comptées (comme les rapports), avec les mêmes critères. */
  async exporter(): Promise<void> {
    try {
      await this.api.telecharger('/api/export/diffusions.csv', this.criteres(), 'diffusions.csv');
    } catch (e) {
      this.toasts.erreur(e);
    }
  }
}
