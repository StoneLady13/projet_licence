# GEEK APPLI

Application web de gestion commerciale (PHP/MySQL) avec **tableau de bord intelligent**, **assistant IA intégré** et **architecture stock FIFO/CUMP**.

## Aperçu

GEEK APPLI est un outil de gestion d'entreprise tout-en-un destiné aux PME : ventes & facturation, gestion de stock avancée avec lots et valorisation comptable, suivi finances, dépannages, formations, clients et fournisseurs. Le tout dans une interface moderne inspirée des meilleurs dashboards SaaS (Linear, Notion, Vercel), avec un thème **rouge ergonomique + blanc** et un mode sombre complet.

## Fonctionnalités principales

### Tableau de bord intelligent
- **4 KPIs** avec deltas vs période précédente (CA 30j, marge réelle, créances clients, trésorerie nette)
- **Sparklines SVG** générées côté serveur sur chaque KPI
- **Graphiques Chart.js** : évolution CA (semaine / 12 mois en onglets), donut top 5 produits, comparatif revenus/dépenses sur 6 mois
- **Feed d'activité** temps réel
- **Widget "Insights IA"** : jusqu'à 4 alertes contextuelles auto-générées

### Assistant IA intégré
- **Panneau slide-out** (clic baguette magique) + **bouton FAB** flottant
- **Page chat plein écran** dédiée
- **8 intentions détectées** : CA, stocks, clients, marges, créances, anomalies, recommandations, overview
- **Snapshot temps réel** des données métier injecté à chaque réponse
- **Insights quotidiens** : croissance/baisse CA, rupture imminente (calculée via vitesse de vente 30j), créances âgées, anomalies de dépenses, marge en érosion, etc.
- **Mode stub intelligent** — prêt à brancher Claude API (slot prévu)

### Architecture stock FIFO/CUMP
- Lots avec dates d'entrée/péremption + traçabilité complète
- Méthode FIFO ou CUMP configurable
- Calcul CUMP automatique à chaque entrée
- Décrémentation FIFO sur les ventes
- Journal de mouvements (entrée/sortie/ajustement)
- Alertes prédictives de rupture (basées sur le rythme réel de vente)

### Vente & facturation
- Caisse multi-produits avec autocomplete
- Calcul auto : sous-total, remise, TVA, total TTC, marge réelle
- 5 modes de paiement, 4 statuts (payée, partiellement payée, impayée, annulée)
- Numérotation de facture configurable (préfixe + année + séquence)
- Facture A4 imprimable (PDF via navigateur)
- Filigrane "ANNULÉE" si statut annulée

### Notifications & alertes
- Cloche topbar avec compteur de notifications non lues
- Ruptures de stock + alertes
- Factures impayées anciennes (≥14 jours)
- Produits dormants (paramétrable, 60j par défaut)
- Péremptions proches (paramétrable, 30j par défaut)

### Recherche globale (Cmd/Ctrl+K)
Palette de commandes type Linear/Vercel : 22 commandes indexées par groupe, navigation clavier complète.

### Exports
Centre d'exports avec 4 modules (ventes, clients, stock, finance) en CSV UTF-8 (compatible Excel) ou HTML imprimable (PDF via le dialogue d'impression du navigateur).

### Modules CRUD complets
Produits, fournisseurs, clients, ventes, dépannages, dépenses, revenus, formations, étudiants, utilisateurs, paramètres entreprise — avec popups "voir plus" snappy (animation spring), recherche live, validation côté serveur, soft delete via confirmation.

## Stack technique

- **Backend** : PHP 7.4+ (compatible 7.4 à 8.1), MySQL/MariaDB, PDO
- **Frontend** : HTML5, CSS3 (CSS custom properties + grid + flexbox), JavaScript vanilla (ES6+)
- **UI** : Bootstrap 5.3 (modals + dropdowns uniquement), Chart.js 4.4, Font Awesome 4
- **Pas de framework** PHP — code direct dans `pages/*.php` inclus via `accueil.php` / `body.php`
- **Pas de Composer** ni `npm` requis — projet 100% WAMP-friendly

## Installation

### Prérequis
- WAMP / XAMPP / MAMP avec PHP 7.4+ et MySQL 5.7+
- Un navigateur récent (Chrome, Firefox, Edge, Safari)

### Étapes
1. **Cloner** le repo dans `www/` de votre serveur local :
   ```bash
   git clone https://github.com/StoneLady13/projet_licence.git web
   ```
2. **Créer la base** dans phpMyAdmin :
   ```sql
   CREATE DATABASE bd_gestioncommercial CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. **Importer le schéma de base** : `bdAscenciav1.sql`
4. **Exécuter les migrations** dans l'ordre :
   - `http://localhost/web/migrations/run_migration.php` (stock FIFO/CUMP)
   - `http://localhost/web/migrations/run_phase1.php` (vente, clients, paramètres)
5. **Configurer la connexion** dans `config/database.php` si nécessaire (par défaut : localhost, root, sans mot de passe)
6. **Ouvrir** `http://localhost/web/` et créer un compte via le lien "Créer un compte"

## Structure du projet

```
web/
├── accueil.php              # Router principal (auth + dispatch)
├── body.php                 # Map page_id → pages/xxx.php
├── header.php               # Sidebar + topbar (notifications, IA, theme toggle)
├── footer.php               # Mounts globaux (modals, scripts)
├── index.php                # Page de connexion (split-screen)
├── signup.php               # Création de compte
├── logout.php
├── config/
│   └── database.php         # PDO connexion
├── includes/
│   ├── auth.php             # Helpers session
│   ├── stock_manager.php    # StockManager (FIFO/CUMP, transactions atomiques)
│   ├── ai_service.php       # AIService (stub + slot Claude API)
│   ├── dashboard_data.php   # KPIs avec tendances + sparklines SVG
│   ├── notifications.php    # NotificationCenter
│   └── exporters.php        # CSV UTF-8 + HTML imprimable
├── css/
│   ├── modern.css           # Thème principal (rouge ergonomique + dark mode)
│   └── font-awesome.css
├── js/
│   ├── crud.js              # Toast, modal, validation, fetch helpers
│   ├── theme.js             # Toggle light/dark
│   ├── command_palette.js   # Cmd+K
│   ├── ai_chat.js           # Panneau IA slide-out + FAB
│   ├── notifications.js     # Dropdown notifications
│   └── dashboard_charts.js  # Chart.js setup
├── pages/
│   ├── dashboard.php        # Dashboard intelligent
│   ├── vente.php            # Caisse multi-produits
│   ├── facture.php          # Facture imprimable (page standalone)
│   ├── clients.php
│   ├── produits.php
│   ├── stocks_dash.php
│   ├── stock_entrees.php
│   ├── stock_mouvements.php
│   ├── stock_parametres.php
│   ├── fournisseurs.php
│   ├── finance_dash.php
│   ├── revenus.php
│   ├── depenses.php
│   ├── depannage.php
│   ├── formations.php
│   ├── users.php
│   ├── parametres_entreprise.php
│   ├── ai_assistant.php     # Chat IA plein écran
│   ├── exports.php          # Centre d'exports
│   └── notifications_api.php
├── migrations/              # Migrations SQL + scripts de smoke test
├── fonts/
├── images/
└── assets/
```

## Captures d'écran

> À ajouter : dashboard, chat IA, page vente avec panier, page facture imprimable.

## Branchement de la vraie API IA (optionnel)

Le module IA fonctionne par défaut en **mode stub intelligent** : les réponses sont composées à partir de règles + données business temps réel (pas du texte aléatoire). Pour brancher la vraie API Claude :

1. Ouvrez `includes/ai_service.php`
2. Décommentez le bloc `callRealAPI()` en bas du fichier
3. Définissez la variable d'environnement `CLAUDE_API_KEY` (clé depuis [console.anthropic.com](https://console.anthropic.com))
4. Ajustez le système prompt dans la méthode si vous voulez personnaliser le ton

Le code est compatible avec le **prompt caching** (recommandé) pour réduire les coûts.

## Raccourcis clavier

| Raccourci | Action |
|---|---|
| `Ctrl/Cmd + K` | Ouvrir la palette de commandes |
| `Esc` | Fermer modal / palette / chat IA |
| `Enter` (chat) | Envoyer la question à l'IA |
| `Shift + Enter` (chat) | Saut de ligne dans la question |

## Licence

Projet de licence universitaire — usage éducatif. Code disponible pour étude et amélioration.

## Auteur

[StoneLady13](https://github.com/StoneLady13)
