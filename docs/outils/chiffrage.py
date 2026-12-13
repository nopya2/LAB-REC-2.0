"""Classeur de chiffrage LAB REC : pilote + exploitation (XAF, formules Excel)."""
import sys
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.comments import Comment
from openpyxl.utils import get_column_letter

OUT = sys.argv[1]
F = "Arial"
BLEU = Font(name=F, color="0000FF")
NOIR = Font(name=F)
GRAS = Font(name=F, bold=True)
VERT = Font(name=F, color="008000")
TITRE = Font(name=F, bold=True, size=14, color="14213D")
SECTION = Font(name=F, bold=True, color="FFFFFF")
FOND_SECTION = PatternFill("solid", fgColor="14213D")
FOND_ENTETE = PatternFill("solid", fgColor="DCE3EE")
JAUNE = PatternFill("solid", fgColor="FFFF00")
FOND_TOTAL = PatternFill("solid", fgColor="FBE3CF")
fin = Side(style="thin", color="B7C0CC")
CADRE = Border(top=fin, bottom=fin, left=fin, right=fin)
XAF = '#,##0;(#,##0);"-"'
EUR = '#,##0 "€";(#,##0 "€");"-"'
PCT = '0.0%;(0.0%);"-"'
WRAP = Alignment(wrap_text=True, vertical="top")

wb = Workbook()

# ------------------------------------------------------------------ Hypothèses
H = wb.active
H.title = "Hypothèses"
ref = {}  # clé -> "'Hypothèses'!$C$n"


def largeurs(ws, cols):
    for i, w in enumerate(cols, 1):
        ws.column_dimensions[get_column_letter(i)].width = w


largeurs(H, [44, 16, 14, 70, 11])
H["A1"] = "LAB REC : hypothèses de chiffrage (montants en francs CFA, hors taxes)"
H["A1"].font = TITRE
H["A2"] = "Bleu = valeur saisie · fond jaune = à confirmer avant envoi au ministère · toutes les autres feuilles se recalculent à partir d'ici."
H["A2"].font = Font(name=F, italic=True, color="555555")
for c, t in zip("ABCDE", ["Hypothèse", "Valeur", "Unité", "Source / justification", "À confirmer"]):
    H[f"{c}4"] = t
    H[f"{c}4"].font = GRAS
    H[f"{c}4"].fill = FOND_ENTETE
    H[f"{c}4"].border = CADRE

ligne = [5]


def section(ws, titre, ncol, r=None):
    r = r or ligne[0]
    ws.cell(r, 1, titre).font = SECTION
    for c in range(1, ncol + 1):
        ws.cell(r, c).fill = FOND_SECTION
    if ws is H:
        ligne[0] += 1
    return r


def hyp(cle, libelle, valeur, unite, source, fmt=XAF, confirmer=False):
    r = ligne[0]
    H.cell(r, 1, libelle).font = NOIR
    c = H.cell(r, 2, valeur)
    c.font = BLEU
    c.number_format = fmt
    if confirmer:
        c.fill = JAUNE
        H.cell(r, 5, "Oui").font = GRAS
    H.cell(r, 3, unite).font = NOIR
    H.cell(r, 4, source).font = NOIR
    for col in range(1, 6):
        H.cell(r, col).border = CADRE
        H.cell(r, col).alignment = WRAP
    ref[cle] = f"'Hypothèses'!$B${r}"
    ligne[0] += 1


def calc(cle, libelle, formule, unite, note, fmt=XAF):
    r = ligne[0]
    H.cell(r, 1, libelle).font = NOIR
    c = H.cell(r, 2, formule)
    c.font = NOIR
    c.number_format = fmt
    H.cell(r, 3, unite)
    H.cell(r, 4, note)
    for col in range(1, 6):
        H.cell(r, col).border = CADRE
        H.cell(r, col).alignment = WRAP
    ref[cle] = f"'Hypothèses'!$B${r}"
    ligne[0] += 1


section(H, "Général", 5)
hyp("eur", "Parité euro / franc CFA", 655.957, "XAF pour 1 €", "Parité fixe BEAC.", fmt="0.000")
hyp("tva", "TVA (taux normal)", 0.18, "%", "Taux normal au Gabon. Un marché public peut être exonéré : à vérifier avec le ministère.", fmt=PCT, confirmer=True)
hyp("imprevus", "Provision pour imprévus (pilote)", 0.10, "%", "Usage courant pour un projet terrain de courte durée.", fmt=PCT)

section(H, "Pilote : périmètre et calendrier", 5)
hyp("n_lieux", "Lieux équipés pendant le pilote", 25, "lieux", "Présentation : 20 à 30 lieux à Libreville et Port-Gentil.", fmt="0")
hyp("n_pg", "dont lieux à Port-Gentil", 8, "lieux", "Répartition indicative ; sert au chiffrage de la mission.", fmt="0")
hyp("taux_secours", "Téléphones de secours", 0.10, "% du parc", "Docs/deploiement-terrain.md : prévoir des appareils de rechange.", fmt=PCT)
calc("n_tel", "Téléphones à acheter", f"={ref['n_lieux']}+ROUNDUP({ref['n_lieux']}*{ref['taux_secours']},0)", "appareils", "Lieux + secours, arrondi au supérieur.", fmt="0")
hyp("m_prep", "Durée : préparer", 2, "mois", "Indexation du répertoire, achats, enrôlement, formation.", fmt="0")
hyp("m_inst", "Durée : installer", 1, "mois", "Pose dans les lieux, vérification de la couverture.", fmt="0")
hyp("m_mes", "Durée : mesurer", 3, "mois", "Fonctionnement réel, comparaison avec les déclarations.", fmt="0")
calc("m_total", "Durée totale du pilote", f"={ref['m_prep']}+{ref['m_inst']}+{ref['m_mes']}", "mois", "", fmt="0")
calc("m_terrain", "Mois avec téléphones en service", f"={ref['m_inst']}+{ref['m_mes']}", "mois", "Les forfaits data ne courent qu'à partir de l'installation.", fmt="0")

section(H, "Matériel et connexion", 5)
hyp("prix_tel", "Téléphone Android d'entrée de gamme", 40000, "XAF / appareil",
    "Prix local donné par le porteur du projet (déc. 2026). Exiger Android 8 ou plus, 3 Go de RAM et un bon micro (docs/deploiement-terrain.md).")
hyp("prix_acc", "Accessoires par lieu", 40000, "XAF / lieu",
    "Support mural antivol, chargeur, câble, multiprise avec parafoudre. Estimation, à faire chiffrer.", confirmer=True)
hyp("prix_sim", "Carte SIM", 1000, "XAF / carte", "Ordre de grandeur opérateurs.")
hyp("data", "Forfait data mensuel par téléphone", 2500, "XAF / mois",
    "Forfait 5 Go (Airtel Gabon : 2 200 F en oct. 2024, arrondi). Besoin mesuré avec compression : ≈ 10 Ko par envoi toutes les 6 s, soit ≈ 6 Mo/h : 1,5 à 2,5 Go/mois pour 8 à 12 h par jour. Sans compression il faudrait 15 Go (6 500 F).", confirmer=True)
hyp("amort", "Durée d'amortissement du matériel", 36, "mois", "Usage courant pour un smartphone en service continu.", fmt="0")
hyp("casse", "Casse, vol, remplacement", 0.10, "% du parc / an", "Provision ; à ajuster après le pilote.", fmt=PCT)

section(H, "Plateforme", 5)
hyp("srv_pilote_eur", "Serveur cloud pendant le pilote", 40, "€ / mois",
    "VPS 8 vCPU / 16 Go + sauvegardes. Peut être remplacé par un hébergement au Gabon (souveraineté).", fmt=EUR)
hyp("srv_expl_eur", "Serveurs en exploitation (avec redondance)", 120, "€ / mois", "Deux serveurs + sauvegarde externalisée.", fmt=EUR)
hyp("mdm", "Gestion de flotte (MDM)", 0, "XAF / appareil / mois",
    "Headwind MDM auto-hébergé : sans licence. Alternative Scalefusion : 2 $ / appareil / mois (≈ 1 150 F).")

section(H, "Personnel et frais du pilote", 5)
hyp("tjm", "Ingénierie et direction de projet : taux journalier", 150000, "XAF / jour",
    "Prix d'une journée de travail du prestataire (vous ou votre société) : adaptation du logiciel, déploiement, support, rapport. Couvre votre rémunération, vos charges et vos frais.", confirmer=True)
hyp("j_prep", "Jours d'ingénierie : préparer", 30, "jours", "Paramétrage, import du répertoire, enrôlement, formation.", fmt="0")
hyp("j_inst", "Jours d'ingénierie : installer", 15, "jours", "Encadrement des poses, contrôle de la couverture.", fmt="0")
hyp("j_mes", "Jours d'ingénierie : mesurer", 20, "jours", "Support, corrections, suivi hebdomadaire.", fmt="0")
hyp("j_rapport", "Jours d'ingénierie : rapport et décision", 10, "jours", "Bilan chiffré, recommandations, présentation.", fmt="0")
hyp("sal_tech", "Technicien terrain : coût mensuel", 400000, "XAF / mois",
    "Valeur retenue par le porteur du projet (fourchette au Gabon : 400 000 à 800 000 F, Africarrieres).")
hyp("n_tech_inst", "Techniciens pendant l'installation", 2, "personnes", "", fmt="0")
hyp("n_tech_mes", "Techniciens pendant la mesure", 1, "personne", "Maintenance et contrôles.", fmt="0")
hyp("sal_saisie", "Agent de saisie (indexation du répertoire)", 200000, "XAF / mois",
    "Peut être mis à disposition par le BUGADA : la ligne passe alors à zéro.", confirmer=True)
hyp("n_saisie", "Agents de saisie", 2, "personnes", "", fmt="0")
hyp("m_saisie", "Durée de l'indexation", 2, "mois", "Pendant la phase « préparer ».", fmt="0")
hyp("formation", "Formation (agents BUGADA, gérants des lieux)", 600000, "XAF forfait", "Deux sessions : salle, supports imprimés, collation.")
hyp("transport", "Transport local", 100000, "XAF / mois", "Libreville, pendant installation et mesure.")
hyp("billet", "Billet Libreville ↔ Port-Gentil (aller-retour)", 180000, "XAF / personne", "Ordre de grandeur ; à confirmer.", confirmer=True)
hyp("perdiem", "Hébergement et repas en mission", 60000, "XAF / nuit", "")
hyp("n_mission", "Personnes en mission à Port-Gentil", 2, "personnes", "", fmt="0")
hyp("nuits", "Nuits de mission", 6, "nuits", "", fmt="0")

section(H, "Exploitation après le pilote", 5)
hyp("equipe", "Équipe plateforme (exploitation, maintenance, support)", 1000000, "XAF / mois",
    "Ingénieur d'exploitation + maintenance logicielle à temps partagé.", confirmer=True)
hyp("lieux_par_tech", "Lieux suivis par technicien", 100, "lieux", "Une visite par lieu et par mois environ.", fmt="0")
hyp("transport_tech", "Transport par technicien", 150000, "XAF / mois", "")
hyp("marge", "Marge du prestataire", 0.20, "%", "Bénéfice du prestataire ajouté au coût complet en exploitation : paie le risque, les évolutions du logiciel et la trésorerie.", fmt=PCT, confirmer=True)
hyp("etab", "Établissements redevables (Grand Libreville)", 1300, "établissements",
    "Gabonreview (mars 2026) : 1 300 à 2 400. Hypothèse basse.", fmt="#,##0")

section(H, "Perceptions du BUGADA (estimation, faute de chiffres publiés)", 5)
hyp("redevance_moy", "Redevance moyenne payée par un établissement", 150000, "XAF / an",
    "Gabonreview : 100 000 F en 2025 (tarif réduit), 250 000 F avant le Covid, jusqu'à 1,2 M F facturés en 2026 à certains bars. Valeur prudente.", confirmer=True)
hyp("recouv", "Part des établissements qui paient aujourd'hui", 0.40, "%",
    "Inconnu. Le directeur général du BUGADA évoque un « faible niveau de recouvrement » (Gabonreview, déc. 2026).", fmt=PCT, confirmer=True)
calc("perceptions", "Perceptions annuelles estimées (lieux sonorisés)", f"={ref['etab']}*{ref['recouv']}*{ref['redevance_moy']}", "XAF / an",
     "Établissements × part qui paie × redevance moyenne. À remplacer par le chiffre officiel dès qu'il est connu.")
hyp("fg", "Frais de gestion du BUGADA", 0.15, "% des perceptions", "Inconnu : valeur par défaut des barèmes LAB REC. À demander au BUGADA.", fmt=PCT, confirmer=True)

section(H, "Effet attendu de LAB REC et intéressement", 5)
hyp("gain_recouv", "Hausse du recouvrement (scénario central)", 0.15, "points",
    "Lieux équipés dont la diffusion est prouvée, contrôles ciblés grâce à la carte, factures justifiées. Autres scénarios dans la feuille Gains.", fmt=PCT, confirmer=True)
hyp("int_taux", "Intéressement sur la hausse des perceptions", 0.05, "% de la hausse", "Proposition.", fmt=PCT)
hyp("int_plafond", "Plafond annuel de l'intéressement", 10000000, "XAF / an", "Proposition.")
hyp("panel", "Nombre de lieux équipés retenu pour la feuille Gains", 100, "lieux", "50, 100, 200 ou 300 (colonnes de la feuille Exploitation).", fmt="0")

# ------------------------------------------------------------------ Budget pilote
B = wb.create_sheet("Budget pilote")
largeurs(B, [34, 52, 12, 16, 10, 18])
B["A1"] = "Budget du pilote : 6 mois, lieux équipés à Libreville et Port-Gentil"
B["A1"].font = TITRE
B["A2"] = "=\"Périmètre : \"&" + ref["n_lieux"] + "&\" lieux, \"&" + ref["m_total"] + "&\" mois. Montants en francs CFA hors taxes.\""
B["A2"].font = Font(name=F, italic=True, color="555555")
for c, t in zip("ABCDEF", ["Poste", "Détail", "Quantité", "Prix unitaire", "Mois", "Montant HT"]):
    B[f"{c}4"] = t
    B[f"{c}4"].font = GRAS
    B[f"{c}4"].fill = FOND_ENTETE
    B[f"{c}4"].border = CADRE

r = 5
sous_totaux = []


def bloc(titre, lignes):
    global r
    section(B, titre, 6, r)
    r += 1
    debut = r
    for poste, detail, q, pu, mois in lignes:
        B.cell(r, 1, poste)
        B.cell(r, 2, detail)
        B.cell(r, 3, q).number_format = "#,##0"
        B.cell(r, 4, pu).number_format = XAF
        B.cell(r, 5, mois).number_format = "0"
        B.cell(r, 6, f"=C{r}*D{r}*E{r}").number_format = XAF
        for col in range(1, 7):
            B.cell(r, col).border = CADRE
            B.cell(r, col).alignment = WRAP
            B.cell(r, col).font = VERT if col in (3, 4, 5) and isinstance(B.cell(r, col).value, str) else NOIR
        r += 1
    B.cell(r, 1, f"Sous-total {titre.lower()}").font = GRAS
    B.cell(r, 6, f"=SUM(F{debut}:F{r-1})").number_format = XAF
    B.cell(r, 6).font = GRAS
    sous_totaux.append(f"F{r}")
    r += 2


h = lambda k: "=" + ref[k]
bloc("Matériel", [
    ("Téléphones", "Lieux + secours", h("n_tel"), h("prix_tel"), 1),
    ("Accessoires", "Support antivol, chargeur, parafoudre", h("n_lieux"), h("prix_acc"), 1),
    ("Cartes SIM", "Une par téléphone", h("n_tel"), h("prix_sim"), 1),
])
bloc("Connexion et plateforme", [
    ("Forfaits data", "Tous les téléphones, de l'installation à la fin", h("n_tel"), h("data"), h("m_terrain")),
    ("Serveur", "Hébergement de la plateforme", 1, f"={ref['srv_pilote_eur']}*{ref['eur']}", h("m_total")),
    ("Gestion de flotte (MDM)", "Verrouillage kiosque, mises à jour à distance", h("n_tel"), h("mdm"), h("m_terrain")),
])
bloc("Terrain", [
    ("Techniciens : installation", "Pose et réglage dans les lieux", h("n_tech_inst"), h("sal_tech"), h("m_inst")),
    ("Technicien : mesure", "Maintenance et contrôles", h("n_tech_mes"), h("sal_tech"), h("m_mes")),
    ("Transport local", "Libreville", 1, h("transport"), h("m_terrain")),
    ("Mission Port-Gentil : billets", "Aller-retour", h("n_mission"), h("billet"), 1),
    ("Mission Port-Gentil : séjour", "Hébergement et repas (nuits)", f"={ref['n_mission']}*{ref['nuits']}", h("perdiem"), 1),
])
bloc("Répertoire et formation", [
    ("Indexation du répertoire", "Saisie et import des œuvres gabonaises", h("n_saisie"), h("sal_saisie"), h("m_saisie")),
    ("Formation", "Agents BUGADA et gérants des lieux", 1, h("formation"), 1),
])
bloc("Ingénierie et direction de projet", [
    ("Préparer", "Paramétrage, import, enrôlement", h("j_prep"), h("tjm"), 1),
    ("Installer", "Encadrement des poses", h("j_inst"), h("tjm"), 1),
    ("Mesurer", "Support, corrections, suivi", h("j_mes"), h("tjm"), 1),
    ("Rapport et décision", "Bilan chiffré et recommandations", h("j_rapport"), h("tjm"), 1),
])
for col in (3, 4, 5):
    for row in range(5, r):
        c = B.cell(row, col)
        if isinstance(c.value, str) and c.value.startswith("='Hyp"):
            c.font = VERT

def total(lib, formule, fmt=XAF, surligne=False):
    global r
    B.cell(r, 1, lib).font = GRAS
    c = B.cell(r, 6, formule)
    c.number_format = fmt
    c.font = GRAS
    if surligne:
        for col in range(1, 7):
            B.cell(r, col).fill = FOND_TOTAL
    pos = f"F{r}"
    r += 1
    return pos

t_couts = total("Total des postes", "=" + "+".join(sous_totaux))
t_impr = total("Imprévus", f"={t_couts}*{ref['imprevus']}")
t_ht = total("TOTAL PILOTE HT", f"={t_couts}+{t_impr}", surligne=True)
t_tva = total("TVA", f"={t_ht}*{ref['tva']}")
t_ttc = total("TOTAL PILOTE TTC", f"={t_ht}+{t_tva}", surligne=True)
r += 1
t_lieu = total("Coût HT par lieu équipé", f"={t_ht}/{ref['n_lieux']}")
t_eur = total("Total HT en euros", f"={t_ht}/{ref['eur']}", fmt=EUR)
r += 1
B.cell(r, 1, "Répartition du total HT").font = GRAS
r += 1
noms = ["Matériel", "Connexion et plateforme", "Terrain", "Répertoire et formation", "Ingénierie et direction de projet"]
repart_debut = r
for nom, st in zip(noms, sous_totaux):
    B.cell(r, 1, nom)
    B.cell(r, 6, f"={st}*(1+{ref['imprevus']})/{t_ht}").number_format = PCT
    r += 1
B.freeze_panes = "A5"

# ------------------------------------------------------------------ Exploitation
E = wb.create_sheet("Exploitation")
largeurs(E, [52, 16, 16, 16, 16, 40])
E["A1"] = "Exploitation après le pilote : coût et tarif par lieu équipé et par mois"
E["A1"].font = TITRE
E["A2"] = "Tout compris : téléphone, connexion, maintenance sur place, plateforme, support. Montants HT."
E["A2"].font = Font(name=F, italic=True, color="555555")
E["A4"] = "Nombre de lieux équipés (panel)"
E["A4"].font = GRAS
for i, n in enumerate([50, 100, 200, 300]):
    c = E.cell(4, 2 + i, n)
    c.font = Font(name=F, bold=True, color="0000FF")
    c.fill = FOND_ENTETE
    c.number_format = "0"
E["F4"] = "Scénarios : modifiables"
cols = "BCDE"

rows = {}
er = 6


def eligne(cle, lib, formule_fn, fmt=XAF, gras=False, note="", fond=None):
    global er
    E.cell(er, 1, lib).font = GRAS if gras else NOIR
    for col in cols:
        c = E[f"{col}{er}"]
        c.value = formule_fn(col)
        c.number_format = fmt
        c.font = GRAS if gras else NOIR
        if fond:
            c.fill = fond
    if fond:
        E.cell(er, 1).fill = fond
    E.cell(er, 6, note).font = Font(name=F, italic=True, color="555555")
    rows[cle] = er
    er += 1


section(E, "Coûts fixes de la plateforme (par mois)", 6, er); er += 1
eligne("equipe", "Équipe plateforme", lambda c: "=" + ref["equipe"])
eligne("srv", "Serveurs", lambda c: f"={ref['srv_expl_eur']}*{ref['eur']}")
eligne("fixe", "Total fixe", lambda c: f"={c}{rows['equipe']}+{c}{rows['srv']}", gras=True)
eligne("fixe_lieu", "Fixe ramené à un lieu", lambda c: f"={c}{rows['fixe']}/{c}$4", note="Diminue quand le panel grandit.")
er += 1
section(E, "Coûts variables par lieu (par mois)", 6, er); er += 1
eligne("amort", "Matériel amorti (téléphone + secours + accessoires)",
       lambda c: f"=({ref['prix_tel']}*(1+{ref['taux_secours']})+{ref['prix_acc']})/{ref['amort']}")
eligne("casse", "Casse et vol", lambda c: f"={ref['prix_tel']}*{ref['casse']}/12")
eligne("data", "Forfait data", lambda c: "=" + ref["data"])
eligne("mdm", "Gestion de flotte (MDM)", lambda c: "=" + ref["mdm"])
eligne("tech", "Maintenance sur place (technicien + transport)",
       lambda c: f"=({ref['sal_tech']}+{ref['transport_tech']})/{ref['lieux_par_tech']}")
eligne("var", "Total variable par lieu", lambda c: f"=SUM({c}{rows['amort']}:{c}{rows['tech']})", gras=True)
er += 1
section(E, "Tarif", 6, er); er += 1
eligne("cout", "Coût complet par lieu et par mois", lambda c: f"={c}{rows['fixe_lieu']}+{c}{rows['var']}", gras=True)
eligne("plancher", "Prix avec marge", lambda c: f"={c}{rows['cout']}*(1+{ref['marge']})")
eligne("tarif", "TARIF PROPOSÉ (arrondi au millier supérieur)",
       lambda c: f"=CEILING({c}{rows['plancher']},1000)", gras=True, fond=FOND_TOTAL,
       note="Remplacez par un montant saisi pour négocier.")
eligne("an", "Facture annuelle du socle (HT)", lambda c: f"={c}{rows['tarif']}*{c}$4*12", gras=True)
eligne("an_ttc", "Facture annuelle du socle (TTC)", lambda c: f"={c}{rows['an']}*(1+{ref['tva']})")
eligne("par_etab", "Coût annuel par établissement redevable", lambda c: f"={c}{rows['an']}/{ref['etab']}",
       note="Le panel sert à répartir l'argent de tous les redevables.")
eligne("part_fixe", "Part des coûts fixes dans le coût complet", lambda c: f"={c}{rows['fixe_lieu']}/{c}{rows['cout']}", fmt=PCT)
E.freeze_panes = "B5"

# ------------------------------------------------------------------ Gains
Q = wb.create_sheet("Gains")
largeurs(Q, [60, 17, 17, 17, 17, 44])
Q["A1"] = "Qui gagne quoi : BUGADA, ayants droit, prestataire (par an, en exploitation)"
Q["A1"].font = TITRE
Q["A2"] = "=\"Panel de \"&" + ref["panel"] + "&\" lieux équipés. Colonnes : hausse du recouvrement grâce à LAB REC (points de pourcentage).\""
Q["A2"].font = Font(name=F, italic=True, color="555555")
Q["A4"] = "Hausse du recouvrement"
Q["A4"].font = GRAS
for i, p in enumerate([0.05, 0.10, 0.15, 0.25]):
    c = Q.cell(4, 2 + i, p)
    c.font = Font(name=F, bold=True, color="0000FF")
    c.fill = FOND_ENTETE
    c.number_format = '"+"0" pts"' if False else '+0%;-0%;0%'
Q["F4"] = "Scénarios : modifiables (+15 points = central)"
qc = "BCDE"
plage = lambda ligne: f"Exploitation!$B${ligne}:$E${ligne}"
choix = f"MATCH({ref['panel']},Exploitation!$B$4:$E$4,0)"
tarif_panel = f"INDEX({plage(rows['tarif'])},{choix})"
cout_panel = f"INDEX({plage(rows['cout'])},{choix})"
qr = 5
qrows = {}


def qligne(cle, lib, fn, fmt=XAF, gras=False, fond=None, note=""):
    global qr
    Q.cell(qr, 1, lib).font = GRAS if gras else NOIR
    for col in qc:
        c = Q[f"{col}{qr}"]
        c.value = fn(col)
        c.number_format = fmt
        c.font = GRAS if gras else NOIR
        if fond:
            c.fill = fond
    if fond:
        Q.cell(qr, 1).fill = fond
    Q.cell(qr, 6, note).font = Font(name=F, italic=True, color="555555")
    qrows[cle] = qr
    qr += 1


def qsection(titre):
    global qr
    section(Q, titre, 6, qr)
    qr += 1


qsection("Perceptions")
qligne("avant", "Perceptions actuelles (estimées)", lambda c: "=" + ref["perceptions"], note="Voir Hypothèses : à remplacer par le chiffre officiel.")
qligne("apres", "Perceptions avec LAB REC", lambda c: f"={ref['etab']}*MIN(1,{ref['recouv']}+{c}$4)*{ref['redevance_moy']}")
qligne("hausse", "Hausse des perceptions", lambda c: f"={c}{qrows['apres']}-{c}{qrows['avant']}", gras=True)
qsection("Ayants droit (auteurs, compositeurs, interprètes, éditeurs)")
qligne("ayants", "Supplément à leur répartir", lambda c: f"={c}{qrows['hausse']}*(1-{ref['fg']})", gras=True,
       note="Et une répartition selon les diffusions réelles.")
qsection("BUGADA")
qligne("fg", "Frais de gestion supplémentaires", lambda c: f"={c}{qrows['hausse']}*{ref['fg']}")
qligne("socle", "Socle payé au prestataire", lambda c: f"={tarif_panel}*{ref['panel']}*12")
qligne("inter", "Intéressement payé au prestataire", lambda c: f"=MIN({c}{qrows['hausse']}*{ref['int_taux']},{ref['int_plafond']})")
qligne("solde", "Solde pour le BUGADA s'il paie le socle", lambda c: f"={c}{qrows['fg']}-{c}{qrows['socle']}-{c}{qrows['inter']}",
       gras=True, fond=FOND_TOTAL)
qligne("solde_min", "Solde pour le BUGADA si le ministère paie le socle", lambda c: f"={c}{qrows['fg']}-{c}{qrows['inter']}", gras=True)
qsection("Prestataire")
qligne("ca", "Chiffre d'affaires", lambda c: f"={c}{qrows['socle']}+{c}{qrows['inter']}")
qligne("cout", "Coût complet du service", lambda c: f"={cout_panel}*{ref['panel']}*12",
       note="Matériel, connexion, techniciens, serveurs, équipe.")
qligne("benef", "Bénéfice (marge + intéressement)", lambda c: f"={c}{qrows['ca']}-{c}{qrows['cout']}", gras=True, fond=FOND_TOTAL)
qligne("equipe", "Équipe plateforme comprise dans le coût", lambda c: f"={ref['equipe']}*12",
       note="Si c'est vous qui faites tourner la plateforme, cette somme vous rémunère aussi.")
qr += 1
Q.cell(qr, 1, "Hausse du recouvrement qui rembourse le socle au BUGADA").font = GRAS
c = Q.cell(qr, 2, f"=IFERROR({tarif_panel}*{ref['panel']}*12/({ref['etab']}*{ref['redevance_moy']}*({ref['fg']}-{ref['int_taux']})),0)")
c.number_format = '+0%;-0%;0%'
c.font = GRAS
Q.cell(qr, 3, "en points, tant que l'intéressement n'atteint pas son plafond").font = Font(name=F, italic=True, color="555555")
qrows["seuil"] = qr
qr += 1
Q.cell(qr, 1, "Pendant le pilote : ingénierie facturée par le prestataire").font = GRAS
Q.cell(qr, 2, f"='Budget pilote'!{sous_totaux[4]}").number_format = XAF
Q.cell(qr, 2).font = Font(name=F, bold=True, color="008000")
Q.cell(qr, 3, "jours × taux journalier : paie le travail, pas un bénéfice").font = Font(name=F, italic=True, color="555555")
qrows["pilote"] = qr
qr += 2
Q.cell(qr, 1, "Lecture").font = GRAS
qr += 1
for t in [
    "Les ayants droit sont les premiers gagnants : toute hausse des perceptions leur revient, moins les frais de gestion.",
    "Le BUGADA ne garde que ses frais de gestion sur la hausse : seul, il rembourse difficilement le socle.",
    "D'où la proposition : le ministère finance le pilote, puis cofinance le socle tant que le recouvrement n'a pas assez progressé.",
    "Toutes ces valeurs dépendent des perceptions réelles du BUGADA : à obtenir avant toute négociation.",
]:
    Q.cell(qr, 1, "• " + t)
    qr += 1

# ------------------------------------------------------------------ Lisez-moi
L = wb.create_sheet("Lisez-moi", 0)
largeurs(L, [110])
txt = [
    ("LAB REC : chiffrage du pilote et de l'exploitation", TITRE),
    ("Version de travail du 13 décembre 2026. Montants en francs CFA (XAF), hors taxes sauf mention.", Font(name=F, italic=True)),
    ("", NOIR),
    ("Comment lire ce classeur", GRAS),
    ("1. Hypothèses : toutes les valeurs saisies. Bleu = saisie ; fond jaune = à confirmer avant tout envoi.", NOIR),
    ("2. Budget pilote : ce que coûte le pilote de 6 mois, poste par poste (financement ministère).", NOIR),
    ("3. Exploitation : coût complet et tarif par lieu équipé et par mois selon la taille du panel (paiement BUGADA).", NOIR),
    ("4. Gains : ce que gagnent les ayants droit, le BUGADA et le prestataire selon la hausse du recouvrement.", NOIR),
    ("", NOIR),
    ("Conventions", GRAS),
    ("Texte bleu : valeur saisie · texte vert : lien vers la feuille Hypothèses · texte noir : calcul.", NOIR),
    ("Ne saisissez que dans la feuille Hypothèses et dans les lignes de scénarios (en-têtes bleus).", NOIR),
    ("", NOIR),
    ("Mesure du besoin en données (prototype)", GRAS),
    ("384 fenêtres analysées sur la base de démonstration : médiane de 2 610 empreintes par fenêtre de 12 secondes.", NOIR),
    ("Une fenêtre de 12 s est envoyée toutes les 6 s. Mesure sur de vraies empreintes : ≈ 30 Ko par envoi en clair, ≈ 10 Ko compressé (gzip, −66 %).", NOIR),
    ("Avec compression : ≈ 6 Mo par heure d'écoute, soit 1,5 à 2,5 Go par mois pour 8 à 12 h d'ouverture par jour : un forfait de 5 Go suffit.", NOIR),
    ("Sans compression, il faudrait ≈ 18 Mo par heure et un forfait de 15 Go (6 500 F au lieu de 2 500 F).", NOIR),
    ("", NOIR),
    ("Sources", GRAS),
    ("Téléphones : prix Jumia Côte d'Ivoire (Galaxy A06, A16, Tecno Spark), relevés en décembre 2026.", NOIR),
    ("Forfaits data : offres Airtel Gabon et Moov Africa Gabon, avril 2026.", NOIR),
    ("Salaires : Africarrieres, grille des salaires au Gabon (technicien spécialisé 400 000 à 800 000 F).", NOIR),
    ("Gestion de flotte : grille tarifaire Scalefusion (Essential 2 $ par appareil et par mois) ; Headwind MDM (open source).", NOIR),
    ("Établissements et redevances : Gabonreview, 26 mars 2026 (1 300 à 2 400 établissements, factures de 1,2 M F).", NOIR),
    ("Test d'un système de monitoring par le BUGADA avec GMC SA : Gabonreview, 11 mai 2026 (coûts pris en charge par le BUGADA).", NOIR),
]
for i, (t, f) in enumerate(txt, 1):
    L.cell(i, 1, t).font = f

for ws in wb.worksheets:
    ws.sheet_view.showGridLines = False
    for row in ws.iter_rows():
        for c in row:
            if c.font and c.font.name != F:
                c.font = Font(name=F, bold=c.font.bold, italic=c.font.italic, color=c.font.color, size=c.font.size)

wb.save(OUT)
import json
json.dump({"budget": f"'Budget pilote'!{t_ht}", "ttc": f"'Budget pilote'!{t_ttc}", "parLieu": f"'Budget pilote'!{t_lieu}", "eur": f"'Budget pilote'!{t_eur}",
           "sousTotaux": [f"'Budget pilote'!{x}" for x in sous_totaux], "tarifs": [f"Exploitation!{c}{rows['tarif']}" for c in cols],
           "annuel": [f"Exploitation!{c}{rows['an']}" for c in cols], "panels": [f"Exploitation!{c}4" for c in cols],
           "parEtab": f"Exploitation!C{rows['par_etab']}", "imprevus": ref["imprevus"], "nTel": ref["n_tel"], "nLieux": ref["n_lieux"],
           "intTaux": ref["int_taux"], "perceptions": ref["perceptions"], "gains": {k: [f"Gains!{c}{qrows[k]}" for c in qc] for k in ["hausse", "ayants", "fg", "socle", "inter", "solde", "solde_min", "benef"]}, "seuil": f"Gains!B{qrows['seuil']}", "intPlafond": ref["int_plafond"], "etab": ref["etab"], "data": ref["data"]},
          open(OUT + ".cellules.json", "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print("ok", OUT)
