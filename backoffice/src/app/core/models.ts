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

export type Origine = 'national' | 'etranger';

export const ORIGINES: Record<Origine, string> = { national: 'National', etranger: 'Étranger' };

/** Répertoire diffusé (GET /api/stats/repertoire) : code null = œuvres non renseignées. */
export interface Repertoire {
  origines: { origine: Origine | null; diffusions: number }[];
  genres: { code: string | null; libelle: string | null; diffusions: number }[];
  langues: { code: string | null; libelle: string | null; diffusions: number }[];
}

export type StatutIndexation = 'sans_audio' | 'en_attente' | 'en_cours' | 'indexee' | 'erreur';

export interface Oeuvre {
  '@id'?: string;
  id: number;
  titre: string;
  artiste: string;
  album?: string | null;
  isrc?: string | null;
  /** national, etranger ou null (non renseigné). */
  origine?: Origine | null;
  /** Codes des listes « genres musicaux » et « langues » (Administration › Référentiels). */
  genre?: string | null;
  langue?: string | null;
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
  /** Code de la liste « catégories de lieu » (Administration › Référentiels). */
  categorie?: string | null;
  surfaceM2?: number | null;
  nbPlaces?: number | null;
  musiqueLive?: boolean;
  soirees?: boolean;
  ouvertureNuit?: boolean;
  saisonnier?: boolean;
  baremeImpose?: { '@id'?: string; id: number; code: string; nom: string } | null;
  /** Jour ISO (1 = lundi … 7 = dimanche) → plages [« HH:MM », « HH:MM »] ; null = non renseignées. */
  horaires?: Record<string, [string, string][]> | null;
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
  /** inconnu (jamais de signal de vie), actif, inactif (plus de signal) ou arrete (écoute arrêtée par l'agent). */
  etat?: EtatAppareil;
  etatDepuis?: string | null;
  dernierSignal?: string | null;
  batteriePct?: number | null;
  enCharge?: boolean | null;
  fileAttente?: number | null;
  niveauDb?: number | null;
  niveauMoyenDb?: number | null;
  temperatureC?: number | null;
  reseau?: string | null;
  alerteLocale?: string | null;
  /** Jeton propre au téléphone (enrôlé par code) et valide. */
  enrole?: boolean;
  enroleLe?: string | null;
  revoqueLe?: string | null;
}

export interface Enrolement {
  id: number;
  code: string;
  nom?: string | null;
  lieu?: { id: number; nom: string } | null;
  expireLe: string;
  utiliseLe?: string | null;
  appareil?: { id: number; nom: string } | null;
  statut: 'actif' | 'utilise' | 'expire';
  creePar: string;
  createdAt: string;
}

export interface CouvertureJour {
  jour: string;
  minutesOuverture: number;
  minutesCouvertesOuverture: number;
  minutesCouvertes: number;
}

export interface CouvertureLieu {
  lieu: { id: number; nom: string; type: string; ville?: string | null };
  horairesDefinis: boolean;
  minutesOuverture: number;
  minutesCouvertesOuverture: number;
  minutesCouvertes: number;
  minutesHorsHoraires: number | null;
  taux: number | null;
  jours?: CouvertureJour[];
}

export type EtatAppareil = 'inconnu' | 'actif' | 'inactif' | 'arrete';

export interface EvenementAppareil {
  id: number;
  appareilId: number;
  appareilNom: string;
  type: 'demarre' | 'arrete' | 'inactif' | 'retabli' | 'alerte' | 'alerte_levee' | 'enrole' | 'revoque';
  niveau: 'info' | 'erreur' | 'succes' | 'alerte';
  message: string;
  createdAt: string;
}

/** Message publié par le hub Mercure sur le sujet des appareils. */
export interface EvenementTempsReel {
  id: number;
  type: EvenementAppareil['type'];
  niveau: EvenementAppareil['niveau'];
  message: string;
  date: string;
  appareil: { id: number; nom: string; etat: EtatAppareil; lieu?: string | null };
}

export interface Diffusion {
  id: number;
  oeuvre: { id: number; titre: string; artiste: string; isrc?: string | null; origine?: Origine | null; genre?: string | null };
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

/** État du téléphone d'un lieu sur la carte : celui de ses appareils, ou « aucun » sans téléphone affecté. */
export type EtatTelephoneLieu = EtatAppareil | 'aucun';

/** Un lieu de la carte du tableau de bord (GET /api/stats/carte). */
export interface LieuCarte {
  id: number;
  nom: string;
  type: string;
  ville?: string | null;
  quartier?: string | null;
  latitude: number | null;
  longitude: number | null;
  diffusions: number;
  oeuvres: number;
  couverture: { taux: number | null; horairesDefinis: boolean; minutesCouvertes: number; minutesOuverture: number } | null;
  /** Impayés à ce jour, indépendants de la période. */
  redevance: {
    reste: number;
    nbImpayes: number;
    nbRetard: number;
    dernierAvis: { id: number; numero?: string | null; statut: StatutAvis; periodeDebut: string; periodeFin: string; devise: string } | null;
  };
  etatTelephone: EtatTelephoneLieu;
  appareils: { id: number; nom: string; etat: EtatAppareil; dernierSignal?: string | null }[];
}

export interface DonneesCarte {
  devise: string;
  /** false si la période dépasse 92 jours : pas de couverture. */
  couvertureCalculee: boolean;
  lieux: LieuCarte[];
}

/** Diffusions par jour de la semaine (1 = lundi) et heure locale (GET /api/stats/heures). */
export interface StatHeure {
  jour: number;
  heure: number;
  diffusions: number;
}

/** Résumé d'un avis renvoyé par GET /api/lieux/{id}/redevance. */
export interface AvisResume {
  id: number;
  numero?: string | null;
  periode: string;
  statut: StatutAvis;
  montantTotal: number;
  penalites: number;
  montantPaye: number;
  resteAPayer: number;
  dateEcheance?: string | null;
  devise: string;
}

/** Redevance d'un lieu : estimation de la période en cours et avis impayés. */
export interface RedevanceLieu {
  estimation: {
    periode: string;
    debut: string;
    fin: string;
    bareme: string;
    modeCalcul: string;
    nbDiffusions: number;
    montant: number;
    devise: string;
    detail: LigneCalcul[];
  } | null;
  dernierAvis: AvisResume | null;
  impayes: AvisResume[];
  totalImpaye: number;
}

/** Ce qu'une œuvre a rapporté (répartitions validées). */
export interface RevenusOeuvre {
  devise: string;
  total: number;
  attente: number;
  brouillon: number;
  parAyantDroit: { ayantDroit: { id: number; nom: string } | null; role: RoleAyantDroit | null; montant: number }[];
  parRepartition: { id: number; encaisseDu: string; encaisseAu: string; valideeLe: string | null; montant: number }[];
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
  /** Catégories de lieu actives du référentiel. */
  categories: { code: string; libelle: string }[];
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

// ───────────────────────────── Référentiels

export type TypeReferentiel = 'categorie_lieu' | 'genre_musical' | 'langue' | 'ville';

export const TYPES_REFERENTIEL: Record<TypeReferentiel, { libelle: string; icone: string; aide: string }> = {
  categorie_lieu: { libelle: 'Catégories de lieu', icone: 'ti-building-store', aide: 'Classement des lieux, utilisé par les barèmes « selon des critères ».' },
  genre_musical: { libelle: 'Genres musicaux', icone: 'ti-vinyl', aide: 'Genre des œuvres du catalogue, pour les statistiques du répertoire diffusé.' },
  langue: { libelle: 'Langues', icone: 'ti-language', aide: 'Langue principale des œuvres (ou « instrumental »).' },
  ville: { libelle: 'Villes', icone: 'ti-building-community', aide: 'Villes proposées sur la fiche d\'un lieu. Renommer une ville renomme aussi celle de ses lieux.' },
};

/** Valeur d'une liste gérée par l'administrateur. Le code est immuable ; une valeur utilisée se désactive. */
export interface Referentiel {
  '@id'?: string;
  id: number;
  type: TypeReferentiel;
  code: string;
  libelle: string;
  description?: string | null;
  ordre: number;
  actif: boolean;
}
