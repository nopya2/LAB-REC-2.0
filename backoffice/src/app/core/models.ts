export interface Page<T> {
  items: T[];
  total: number;
}

export type RoleAyantDroit = 'auteur' | 'compositeur' | 'arrangeur' | 'editeur' | 'interprete' | 'producteur';

export const ROLES_AYANT_DROIT: Record<RoleAyantDroit, string> = {
  auteur: 'Auteur', compositeur: 'Compositeur', arrangeur: 'Arrangeur', editeur: 'Éditeur', interprete: 'Interprète', producteur: 'Producteur',
};

/** Ayant droit d'une œuvre, à plat (lecture seule : les clés se gèrent via /api/oeuvres/{id}/cles). */
export interface AyantDroitOeuvre {
  id: number;
  nom: string;
  role: RoleAyantDroit;
  part: number;
}

/** Fiche d'un ayant droit (personne ou société). */
export interface AyantDroit {
  '@id'?: string;
  id: number;
  nom: string;
  nature: 'personne' | 'societe';
  codeIpi?: string | null;
  telephone?: string | null;
  email?: string | null;
  numeroMobileMoney?: string | null;
  actif: boolean;
  createdAt?: string;
}

export type StatutIndexation = 'sans_audio' | 'en_attente' | 'en_cours' | 'indexee' | 'erreur';

export interface Oeuvre {
  '@id'?: string;
  id: number;
  titre: string;
  artiste: string;
  album?: string | null;
  isrc?: string | null;
  ayantsDroit: AyantDroitOeuvre[];
  clesCompletes: boolean;
  dureeSecondes?: number | null;
  statutIndexation: StatutIndexation;
  messageIndexation?: string | null;
  nbEmpreintes: number;
  nomFichierOriginal?: string | null;
  indexeeLe?: string | null;
  createdAt: string;
}

export const TYPES_LIEU: Record<string, string> = {
  bar: 'Bar',
  snack_bar: 'Snack-bar',
  maquis: 'Maquis',
  restaurant: 'Restaurant',
  boite_de_nuit: 'Boîte de nuit',
  hotel: 'Hôtel',
  commerce: 'Commerce',
  autre: 'Autre',
};

export interface Lieu {
  '@id'?: string;
  id: number;
  nom: string;
  type: string;
  adresse?: string | null;
  ville?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  exploitantNom?: string | null;
  exploitantTelephone?: string | null;
  actif: boolean;
  quartier?: string | null;
  categorie?: 'A' | 'B' | 'C' | null;
  surfaceM2?: number | null;
  nbPlaces?: number | null;
  musiqueLive?: boolean;
  soirees?: boolean;
  ouvertureNuit?: boolean;
  saisonnier?: boolean;
  baremeImpose?: { '@id'?: string; id: number; code: string; nom: string } | null;
  createdAt?: string;
}

export interface Appareil {
  '@id'?: string;
  id: number;
  identifiant: string;
  nom?: string | null;
  modele?: string | null;
  versionAppli?: string | null;
  lieu?: { '@id'?: string; id: number; nom: string } | null;
  actif: boolean;
  dernierContact?: string | null;
  derniereLatitude?: number | null;
  derniereLongitude?: number | null;
}

export interface Diffusion {
  id: number;
  oeuvre: { id: number; titre: string; artiste: string; isrc?: string | null };
  lieu: { id: number; nom: string; type: string; ville?: string | null };
  appareil?: { id: number; identifiant: string; nom?: string | null } | null;
  debut: string;
  fin: string;
  dureeSecondes: number;
  scoreConfiance: number;
  scoreMax: number;
  nbDetections: number;
}

export interface Utilisateur {
  '@id'?: string;
  id: number;
  email: string;
  nom: string;
  roles: string[];
}

export interface Reglage {
  cle: string;
  valeur: number;
  type: 'int' | 'float';
  defaut: number;
  min: number;
  max: number;
  libelle: string;
}

export interface Filtre {
  du?: string;
  au?: string;
  lieu?: number | null;
  oeuvre?: number | null;
}

export interface Resume {
  diffusions: number;
  oeuvres: number;
  lieux: number;
  dureeSecondes: number;
  detections: { total: number; reconnues: number };
}

export interface StatOeuvre {
  oeuvreId: number;
  titre: string;
  artiste: string;
  isrc?: string | null;
  diffusions: number;
  lieux: number;
  dureeSecondes: number;
}

export interface StatLieu {
  lieuId: number;
  nom: string;
  type: string;
  ville?: string | null;
  latitude?: number | null;
  longitude?: number | null;
  diffusions: number;
  oeuvres: number;
}

export interface StatPeriode {
  periode: string;
  diffusions: number;
}

/** Notification calculée par le serveur (GET /api/notifications). L'identifiant change quand la situation change. */
export interface Notification {
  id: string;
  niveau: 'info' | 'alerte' | 'erreur' | 'succes';
  icone: string;
  titre: string;
  texte: string;
  date: string;
  lien: string;
}

// ───────────────────────────── Redevances

export type ModeCalcul = 'forfait' | 'criteres' | 'diffusion' | 'mixte';
export type Periodicite = 'mensuelle' | 'trimestrielle' | 'annuelle';

export interface TrancheBareme {
  id?: number;
  critere: 'surface_m2' | 'nb_places' | 'zone' | 'categorie';
  borneMin?: number | null;
  borneMax?: number | null;
  valeur?: string | null;
  montant?: number | null;
  coefficient?: number | null;
}

export interface CoefficientBareme {
  id?: number;
  libelle: string;
  sens: 'majoration' | 'reduction';
  tauxPct: number;
  condition: 'musique_live' | 'soirees' | 'ouverture_nuit' | 'saisonnier' | 'surface_max';
  seuil?: number | null;
}

export interface BaremeVersion {
  id: number;
  numero: number;
  validDu: string;
  validAu?: string | null;
  typesEtablissement: string[];
  modeCalcul: ModeCalcul;
  devise: string;
  periodicite: Periodicite;
  montantForfait?: number | null;
  montantParDiffusion?: number | null;
  forfaitMinimum?: number | null;
  seuilDiffusions?: number | null;
  commentaire?: string | null;
  creePar?: string | null;
  createdAt: string;
  tranches: TrancheBareme[];
  coefficients: CoefficientBareme[];
  libelle: string;
}

export interface Bareme {
  '@id'?: string;
  id: number;
  code: string;
  nom: string;
  description?: string | null;
  actif: boolean;
  createdAt: string;
  versions: BaremeVersion[];
  versionCourante?: BaremeVersion | null;
}

export interface ReferencesBaremes {
  typesEtablissement: string[];
  categories: string[];
  modesCalcul: ModeCalcul[];
  periodicites: Periodicite[];
  criteres: TrancheBareme['critere'][];
  conditions: Record<CoefficientBareme['condition'], string>;
  sens: CoefficientBareme['sens'][];
}

export interface LigneCalcul {
  libelle: string;
  detail: string;
  montant: number;
}

export interface ResultatSimulation {
  bareme: { id: number; code: string; nom: string };
  version: { id: number; numero: number; libelle: string; modeCalcul: ModeCalcul };
  periode: { code: string; libelle: string; periodicite: Periodicite; debut: string; fin: string };
  nbDiffusions: number;
  nbDiffusionsComptees: number;
  periodeEnCours: boolean;
  base: number;
  coefficientPct: number;
  total: number;
  devise: string;
  detail: LigneCalcul[];
  lieu: Record<string, unknown>;
  avertissements: string[];
}

export type StatutAvis = 'a_emettre' | 'emis' | 'paye_partiellement' | 'paye' | 'en_retard' | 'annule';
export type MoyenPaiement = 'especes' | 'mobile_money' | 'virement';

export interface Paiement {
  '@id'?: string;
  id: number;
  datePaiement: string;
  montant: number;
  moyen: MoyenPaiement;
  reference?: string | null;
  commentaire?: string | null;
  enregistrePar?: string | null;
  annule: boolean;
  motifAnnulation?: string | null;
  reparti: boolean;
  createdAt: string;
  avis?: { id: number; numero?: string | null; periodeDebut: string; periodeFin: string; statut: StatutAvis; montantTotal: number; resteAPayer: number };
}

export interface Avis {
  '@id'?: string;
  id: number;
  numero?: string | null;
  lieu: { id: number; nom: string; type: string; ville?: string | null };
  lieuNom: string;
  baremeVersion: { id: number; numero: number; libelle: string; modeCalcul: ModeCalcul; periodicite: Periodicite; bareme: { id: number; code: string; nom: string } };
  periodicite: Periodicite;
  periodeDebut: string;
  periodeFin: string;
  statut: StatutAvis;
  dateEmission?: string | null;
  dateEcheance?: string | null;
  nbDiffusions: number;
  montantBase: number;
  montantTotal: number;
  penalites: number;
  montantPaye: number;
  resteAPayer: number;
  devise: string;
  detail: LigneCalcul[];
  lieuSnapshot: Record<string, unknown> & { avertissements?: string[] };
  motifAnnulation?: string | null;
  emisPar?: string | null;
  calculeLe: string;
  createdAt: string;
  paiements: Paiement[];
}

export interface LigneGeneration {
  lieuId: number;
  lieu: string;
  periode: string | null;
  action: 'cree' | 'recalcule' | 'ignore';
  montant: number | null;
  devise: string | null;
  avisId: number | null;
  message: string | null;
}

export interface Repartition {
  '@id'?: string;
  id: number;
  encaisseDu: string;
  encaisseAu: string;
  statut: 'brouillon' | 'validee';
  nbPaiements: number;
  montantCollecte: number;
  fraisGestionPct: number;
  fraisGestion: number;
  montantNet: number;
  montantAttente: number;
  repriseAttente: number;
  devise: string;
  creePar?: string | null;
  createdAt: string;
  valideeLe?: string | null;
}

export interface Beneficiaire {
  ayantDroitId: number;
  nom: string;
  nature: string;
  numeroMobileMoney?: string | null;
  montant: number;
  oeuvres: number;
}

export interface Beneficiaires {
  beneficiaires: Beneficiaire[];
  attente: number;
  devise: string;
}

export interface LigneRepartition {
  ayantDroitId: number | null;
  ayantDroit: string | null;
  role: RoleAyantDroit | null;
  oeuvreId: number | null;
  oeuvre: string | null;
  avisId: number | null;
  numeroAvis: string | null;
  lieu: string | null;
  origine: 'lieu' | 'pot_commun' | 'reprise';
  nbDiffusions: number;
  part: number | null;
  montant: number;
}

export interface GroupeSynthese {
  cle: string;
  du: number;
  encaisse: number;
  reste: number;
  retard: number;
  avis: number;
}

export interface Synthese {
  devise: string;
  kpis: {
    du: number; encaisse: number; reste: number; retard: number; penalites: number; aEmettre: number;
    tauxRecouvrement: number | null; nbEmis: number; nbRetard: number; nbAEmettre: number;
  };
  parStatut: Record<StatutAvis, { nombre: number; montant: number }>;
  parZone: GroupeSynthese[];
  parType: GroupeSynthese[];
  parMois: GroupeSynthese[];
  reversements: Beneficiaires;
}

export interface ClesOeuvre {
  oeuvre: { id: number; titre: string; artiste: string; isrc?: string | null };
  cles: { id: number; ayantDroit: { id: number; nom: string; nature: string }; role: RoleAyantDroit; part: number }[];
  total: number;
  complet: boolean;
  roles: RoleAyantDroit[];
}

export interface EntreeJournal {
  id: string;
  date: string;
  utilisateur: string;
  action: 'creation' | 'modification' | 'suppression';
  entite: string;
  entiteId?: string | null;
  libelle?: string | null;
  changements: Record<string, [unknown, unknown]>;
}
