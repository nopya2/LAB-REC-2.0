import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/api.service';
import { DonneesCarte, Filtre, Lieu, Repertoire, Resume, StatLieu, StatOeuvre, StatPeriode, TYPES_LIEU } from '../core/models';
import { Barre, BarresComponent } from '../charts/barres.component';
import { ColonnesComponent, Point } from '../charts/colonnes.component';
import { CarteLieuxComponent } from '../charts/carte-lieux.component';
import { RepertoireComponent } from '../charts/repertoire.component';
import { RouterLink } from '@angular/router';
import { jourLocal } from '../core/fuseau';
import { Toasts } from '../ui/toasts';
import { ChoixRechercheComponent, optionsLieux, sourceLieux } from '../ui/choix-recherche.component';

const iso = jourLocal;

@Component({
  selector: 'lr-tableau-de-bord',
  standalone: true,
  imports: [FormsModule, RouterLink, BarresComponent, ColonnesComponent, CarteLieuxComponent, ChoixRechercheComponent, RepertoireComponent],
  template: `
    <div class="page-header d-print-none">
      <div class="container-xl">
        <div class="row g-2 align-items-center">
          <div class="col">
            <div class="page-pretitle">Vue d'ensemble</div>
            <h2 class="page-title">Tableau de bord</h2>
          </div>
          <div class="col-auto ms-auto">
            <div class="btn-list">
              <button class="btn" (click)="exporter('csv')" [disabled]="export()"><i class="ti ti-file-spreadsheet icon"></i>Export CSV</button>
              <button class="btn btn-primary" (click)="exporter('pdf')" [disabled]="export()"><i class="ti ti-file-type-pdf icon"></i>Rapport PDF</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="page-body">
      <div class="container-xl">
        <div class="card mb-3">
          <div class="card-body">
            <div class="row g-2 align-items-end">
              <div class="col-6 col-md-auto">
                <label class="form-label" for="du">Du</label>
                <input id="du" type="date" class="form-control" [(ngModel)]="du" (change)="periodeRapide = null; charger()" />
              </div>
              <div class="col-6 col-md-auto">
                <label class="form-label" for="au">Au</label>
                <input id="au" type="date" class="form-control" [(ngModel)]="au" (change)="periodeRapide = null; charger()" />
              </div>
              <div class="col-12 col-md-3">
                <label class="form-label" for="lieu">Lieu</label>
                <lr-choix-recherche inputId="lieu" [options]="optionsLieux()" [source]="sourceLieux" tous="Tous les lieux" placeholder="Nom, type ou ville…" [(ngModel)]="lieu" (ngModelChange)="charger()" />
              </div>
              <div class="col-12 col-md-auto ms-md-auto">
                <div class="btn-group w-100" role="group" aria-label="Période rapide">
                  @for (p of periodes; track p[0]) {
                    <button type="button" class="btn" [class.active]="periodeRapide === p[0]" (click)="periodeRapide = p[0]; appliquerPeriode()">{{ p[1] }}</button>
                  }
                </div>
              </div>
            </div>
          </div>
          @if (chargement()) { <div class="progress progress-sm lr-chargement"><div class="progress-bar progress-bar-indeterminate"></div></div> }
        </div>

        <div class="row row-deck row-cards mb-3">
          @for (k of indicateurs(); track k.libelle) {
            <div class="col-sm-6 col-lg">
              <div class="card card-sm">
                <div class="card-body">
                  <div class="row align-items-center">
                    <div class="col-auto"><span class="avatar" [class]="k.couleur"><i class="ti icon" [class]="k.icone"></i></span></div>
                    <div class="col">
                      <div class="h2 mb-0 font-weight-medium">{{ k.valeur }}</div>
                      <div class="text-secondary">{{ k.libelle }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          }
        </div>

        <div class="row row-deck row-cards">
          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Top des titres</h3></div>
              <div class="card-body"><lr-barres [items]="barresOeuvres()" /></div>
            </div>
          </div>
          <div class="col-lg-6">
            <div class="card">
              <div class="card-header"><h3 class="card-title">Diffusions par lieu</h3></div>
              <div class="card-body"><lr-barres [items]="barresLieux()" /></div>
            </div>
          </div>
          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <h3 class="card-title">Diffusions dans le temps <span class="card-subtitle ms-2">heure de Libreville</span></h3>
                <div class="card-actions">
                  <div class="btn-group btn-group-sm" role="group" aria-label="Granularité">
                    @for (g of granularites; track g[0]) {
                      <button type="button" class="btn btn-sm" [class.active]="granularite === g[0]" (click)="granularite = g[0]; chargerPeriode()">{{ g[1] }}</button>
                    }
                  </div>
                </div>
              </div>
              <div class="card-body"><lr-colonnes [points]="points()" /></div>
            </div>
          </div>
          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <div>
                  <h3 class="card-title">Répertoire diffusé</h3>
                  <p class="card-subtitle">Origine, genre et langue des œuvres diffusées, selon le classement du catalogue.</p>
                </div>
                <div class="card-actions"><a routerLink="/catalogue">Classer les œuvres</a></div>
              </div>
              <div class="card-body"><lr-repertoire [donnees]="repertoire()" /></div>
            </div>
          </div>
          <div class="col-12">
            <div class="card">
              <div class="card-header">
                <div>
                  <h3 class="card-title">Carte des lieux</h3>
                  <p class="card-subtitle">Cliquez sur un lieu pour sa fiche ; les lieux proches sont regroupés, un clic sur le groupe zoome.</p>
                </div>
              </div>
              <div class="card-body p-0"><lr-carte-lieux [donnees]="carte()" [selection]="lieu" [du]="du" [au]="au" (perimee)="chargerCarte()" /></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  `,
})
export class TableauDeBordComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly toasts = inject(Toasts);

  du = iso(new Date(Date.now() - 29 * 86400_000));
  au = iso(new Date());
  lieu: number | null = null;
  periodeRapide: string | null = '30';
  granularite = 'jour';

  readonly lieux = signal<Lieu[]>([]);
  readonly optionsLieux = computed(() => optionsLieux(this.lieux()));
  readonly sourceLieux = sourceLieux(inject(ApiService));
  readonly resume = signal<Resume | null>(null);
  readonly statsOeuvres = signal<StatOeuvre[]>([]);
  readonly statsLieux = signal<StatLieu[]>([]);
  readonly carte = signal<DonneesCarte | null>(null);
  readonly repertoire = signal<Repertoire | null>(null);
  readonly periode = signal<StatPeriode[]>([]);
  readonly chargement = signal(false);
  readonly export = signal(false);

  readonly periodes: [string, string][] = [['7', '7 jours'], ['30', '30 jours'], ['mois', 'Ce mois'], ['annee', 'Cette année']];
  readonly granularites: [string, string][] = [['heure', 'Heure'], ['jour', 'Jour'], ['semaine', 'Semaine'], ['mois', 'Mois']];
  private readonly nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

  readonly indicateurs = computed(() => {
    const r = this.resume();
    const n = (v: number) => this.nombre.format(v);
    return [
      { libelle: 'diffusions comptées', valeur: n(r?.diffusions ?? 0), icone: 'ti-playlist', couleur: 'bg-primary text-white' },
      { libelle: 'œuvres distinctes', valeur: n(r?.oeuvres ?? 0), icone: 'ti-music', couleur: 'bg-green text-white' },
      { libelle: 'lieux avec diffusions', valeur: n(r?.lieux ?? 0), icone: 'ti-building-store', couleur: 'bg-orange text-white' },
      { libelle: 'de musique identifiée', valeur: n((r?.dureeSecondes ?? 0) / 3600) + ' h', icone: 'ti-clock-hour-4', couleur: 'bg-azure text-white' },
      { libelle: `fenêtres reconnues (${n(r?.detections?.total ?? 0)} analysées)`, valeur: Math.round(this.tauxReconnaissance()) + ' %', icone: 'ti-ear', couleur: 'bg-purple text-white' },
    ];
  });

  readonly tauxReconnaissance = computed(() => {
    const d = this.resume()?.detections;
    return d && d.total > 0 ? (100 * d.reconnues) / d.total : 0;
  });

  readonly barresOeuvres = computed<Barre[]>(() =>
    this.statsOeuvres().map((o) => ({
      libelle: o.titre,
      sous: o.artiste,
      valeur: o.diffusions,
      detail: `${o.lieux} lieu(x) · ${Math.round(o.dureeSecondes / 60)} min${o.isrc ? ' · ' + o.isrc : ''}`,
      lien: `/oeuvres/${o.oeuvreId}`,
    })),
  );

  readonly barresLieux = computed<Barre[]>(() =>
    this.statsLieux().slice(0, 10).map((l) => ({
      libelle: l.nom,
      sous: [TYPES_LIEU[l.type] ?? l.type, l.ville].filter(Boolean).join(' · '),
      valeur: l.diffusions,
      detail: `${l.oeuvres} œuvre(s) différente(s)`,
      lien: `/lieux/${l.lieuId}`,
    })),
  );

  readonly points = computed<Point[]>(() => this.completer(this.periode()));

  ngOnInit(): void {
    this.api.tout<Lieu>('lieux').then((l) => this.lieux.set(l)).catch(() => undefined);
    this.charger();
  }

  private filtre(): Filtre {
    return { du: this.du, au: this.au, lieu: this.lieu };
  }

  appliquerPeriode(): void {
    const maintenant = new Date();
    switch (this.periodeRapide) {
      case '7':
        this.du = iso(new Date(Date.now() - 6 * 86400_000));
        break;
      case '30':
        this.du = iso(new Date(Date.now() - 29 * 86400_000));
        break;
      case 'mois':
        this.du = iso(maintenant).slice(0, 8) + '01';
        break;
      case 'annee':
        this.du = iso(maintenant).slice(0, 5) + '01-01';
        this.granularite = 'mois';
        break;
    }
    this.au = iso(maintenant);
    this.charger();
  }

  async charger(): Promise<void> {
    this.chargement.set(true);
    const f = this.filtre();
    try {
      const [r, o, l, rep] = await Promise.all([this.api.resume(f), this.api.statsOeuvres(f, 10), this.api.statsLieux(f), this.api.repertoire(f)]);
      this.resume.set(r);
      this.repertoire.set(rep);
      this.statsOeuvres.set(o);
      this.statsLieux.set(l);
      await Promise.all([this.chargerPeriode(), this.chargerCarte()]);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.chargement.set(false);
    }
  }

  async chargerCarte(): Promise<void> {
    this.carte.set(await this.api.carte(this.filtre()));
  }

  async chargerPeriode(): Promise<void> {
    this.periode.set(await this.api.statsPeriode(this.filtre(), this.granularite));
  }

  async exporter(format: 'csv' | 'pdf'): Promise<void> {
    this.export.set(true);
    try {
      await this.api.telecharger(format === 'csv' ? '/api/export/diffusions.csv' : '/api/export/rapport.pdf', this.filtre(), `labrec.${format}`);
    } catch (e) {
      this.toasts.erreur(e);
    } finally {
      this.export.set(false);
    }
  }

  /** Les périodes sans diffusion n'existent pas en SQL : on les ajoute à 0 (jour/heure). */
  private completer(serie: StatPeriode[]): Point[] {
    const fmtLong = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeZone: 'UTC' });
    const valeurs = new Map(serie.map((p) => [p.periode.slice(0, 13), p.diffusions]));
    if (this.granularite === 'jour' && this.du && this.au) {
      const pts: Point[] = [];
      for (let t = Date.parse(this.du + 'T00:00:00Z'); t <= Date.parse(this.au + 'T00:00:00Z') && pts.length < 400; t += 86400_000) {
        const d = new Date(t);
        const cle = d.toISOString().slice(0, 13);
        pts.push({ libelle: fmtLong.format(d), court: `${d.getUTCDate()}/${d.getUTCMonth() + 1}`, valeur: valeurs.get(cle) ?? 0 });
      }
      return pts;
    }
    return serie.map((p) => {
      const d = new Date(p.periode + 'Z');
      const court =
        this.granularite === 'heure' ? `${d.getUTCDate()}/${d.getUTCMonth() + 1} ${d.getUTCHours()}h`
        : this.granularite === 'mois' ? new Intl.DateTimeFormat('fr-FR', { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(d)
        : `sem. ${d.getUTCDate()}/${d.getUTCMonth() + 1}`;
      return { libelle: this.granularite === 'mois' ? new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(d) : fmtLong.format(d) + (this.granularite === 'heure' ? ` à ${d.getUTCHours()} h` : ''), court, valeur: p.diffusions };
    });
  }
}
