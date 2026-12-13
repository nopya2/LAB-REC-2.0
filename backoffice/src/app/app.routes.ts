import { Routes } from '@angular/router';
import { adminGuard, connecteGuard } from './core/guards';

export const routes: Routes = [
  { path: 'connexion', loadComponent: () => import('./pages/connexion.component').then((m) => m.ConnexionComponent), title: 'Connexion — LAB REC' },
  {
    path: '',
    canActivate: [connecteGuard],
    loadComponent: () => import('./layout/shell.component').then((m) => m.ShellComponent),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'tableau-de-bord' },
      { path: 'tableau-de-bord', loadComponent: () => import('./pages/tableau-de-bord.component').then((m) => m.TableauDeBordComponent), title: 'Tableau de bord — LAB REC' },
      { path: 'catalogue', loadComponent: () => import('./pages/catalogue.component').then((m) => m.CatalogueComponent), title: 'Catalogue — LAB REC' },
      { path: 'oeuvres/:id', loadComponent: () => import('./pages/oeuvre-detail.component').then((m) => m.OeuvreDetailComponent), title: 'Œuvre — LAB REC' },
      { path: 'lieux', loadComponent: () => import('./pages/lieux.component').then((m) => m.LieuxComponent), title: 'Lieux — LAB REC' },
      { path: 'lieux/:id', loadComponent: () => import('./pages/lieu-detail.component').then((m) => m.LieuDetailComponent), title: 'Lieu — LAB REC' },
      { path: 'appareils', loadComponent: () => import('./pages/appareils.component').then((m) => m.AppareilsComponent), title: 'Appareils — LAB REC' },
      { path: 'couverture', loadComponent: () => import('./pages/couverture.component').then((m) => m.CouvertureComponent), title: 'Couverture — LAB REC' },
      { path: 'diffusions', loadComponent: () => import('./pages/diffusions.component').then((m) => m.DiffusionsComponent), title: 'Diffusions — LAB REC' },
      { path: 'utilisateurs', canActivate: [adminGuard], loadComponent: () => import('./pages/utilisateurs.component').then((m) => m.UtilisateursComponent), title: 'Utilisateurs — LAB REC' },
      { path: 'reglages', canActivate: [adminGuard], loadComponent: () => import('./pages/reglages.component').then((m) => m.ReglagesComponent), title: 'Réglages — LAB REC' },
      { path: 'referentiels', canActivate: [adminGuard], loadComponent: () => import('./pages/referentiels.component').then((m) => m.ReferentielsComponent), title: 'Référentiels — LAB REC' },
      { path: 'journal', canActivate: [adminGuard], loadComponent: () => import('./pages/journal.component').then((m) => m.JournalComponent), title: 'Journal d\'audit — LAB REC' },
      { path: 'ayants-droit', loadComponent: () => import('./pages/ayants-droit.component').then((m) => m.AyantsDroitComponent), title: 'Ayants droit — LAB REC' },
      { path: 'cles', loadComponent: () => import('./pages/cles.component').then((m) => m.ClesComponent), title: 'Clés de répartition — LAB REC' },
      { path: 'redevances', loadComponent: () => import('./pages/redevances/synthese.component').then((m) => m.SyntheseComponent), title: 'Redevances — LAB REC' },
      { path: 'redevances/avis', loadComponent: () => import('./pages/redevances/avis.component').then((m) => m.AvisComponent), title: 'Avis & paiements — LAB REC' },
      { path: 'redevances/repartitions', loadComponent: () => import('./pages/redevances/repartitions.component').then((m) => m.RepartitionsComponent), title: 'Répartitions — LAB REC' },
      { path: 'redevances/baremes', loadComponent: () => import('./pages/redevances/baremes.component').then((m) => m.BaremesComponent), title: 'Barèmes — LAB REC' },
      { path: 'redevances/simulateur', loadComponent: () => import('./pages/redevances/simulateur.component').then((m) => m.SimulateurComponent), title: 'Simulateur — LAB REC' },
    ],
  },
  { path: '**', redirectTo: '' },
];
