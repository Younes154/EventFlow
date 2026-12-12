# EventFlow : billetterie associative

Starter du module **Développement intégré** (BUT 3).
Le starter fournit le socle technique : une API, un front, une authentification et l'infrastructure.
Votre travail consiste à **intégrer des briques hétérogènes** (paiement, files de messages, génération de documents, mail...) en suivant les [fiches tickets](docs/tickets/).

| Brique | Techno | URL en local |
|---|---|---|
| Front | Angular 22 | http://localhost:4200 |
| API + doc OpenAPI | Symfony 7.4 LTS + API Platform 5 | http://localhost:8000/api/docs |
| Base de données | PostgreSQL 16 (branche `sqlite` : SQLite) | `localhost:5432` (eventflow / eventflow) |
| File de messages | RabbitMQ 4 | http://localhost:15672 (guest / guest) |
| Boîte mail de dev | Mailpit | http://localhost:8025 |

Comptes de démo : `user@eventflow.test` et `admin@eventflow.test`, mot de passe `password`.

Ces adresses ne répondent que sur la machine qui lance Docker (ports liés à `127.0.0.1`) : les mots de passe ci-dessus sont ceux de développement, ils ne doivent pas être accessibles depuis le réseau.

---

## Démarrage

Prérequis : **Git** et **Docker Desktop** (ou Docker Engine + Compose v2). Rien d'autre : ni PHP, ni Node, ni Postgres sur votre machine.

```bash
git clone <url-du-depot> eventflow
cd eventflow
docker compose up
```

Le premier lancement prend 3 à 5 minutes (téléchargement des images, `composer install`, `npm ci`).
C'est prêt quand http://localhost:4200 affiche la page de connexion.

Le conteneur `api` prépare tout seul, à chaque démarrage :
dépendances, clés JWT, attente de la base, migrations, files RabbitMQ, données de démo.

### Paiement (Stripe, mode test)

Sans clé Stripe, tout fonctionne sauf le paiement (message « Paiement indisponible »). Pour l'activer, avec un compte Stripe en **mode test** :

1. Copiez la clé secrète `sk_test_...` depuis https://dashboard.stripe.com/test/apikeys.
2. Copiez `.env.example` en `.env` (à la racine), puis renseignez la ligne du relais des webhooks (sans le `#`) :

   ```dotenv
   STRIPE_API_KEY=sk_test_...
   ```

3. Affichez le secret de signature `whsec_...` du relais :

   ```bash
   docker compose run --rm --no-deps stripe listen --print-secret
   ```

4. Créez le fichier `api/.env.local`, pour l'API :

   ```dotenv
   STRIPE_SECRET_KEY=sk_test_...
   STRIPE_WEBHOOK_SECRET=whsec_...
   ```

5. Démarrez avec le relais :

   ```bash
   docker compose --profile stripe up -d
   docker compose restart worker scheduler   # s'ils tournaient déjà : ils relisent les clés
   ```

Pour essayer, inscrivez-vous au « Concert de l'orchestre étudiant » (10 €) et payez avec la carte de test `4242 4242 4242 4242`, une date future et trois chiffres au choix.

⚠️ Les clés vont **uniquement** dans `.env` et `api/.env.local`, ignorés par Git. Jamais dans `api/.env`, qui est suivi par Git.

### Windows

- Activez le backend **WSL 2** dans Docker Desktop.
- Pour de meilleures performances, clonez le dépôt **dans WSL** (`\\wsl$\Ubuntu\home\...`) plutôt que dans `C:\`.
- Fins de ligne et droits d'exécution : l'image Docker répare elle-même `docker-entrypoint.sh`, et `.gitattributes` force les fins de ligne LF. Récupérez quand même le projet avec **`git clone`** plutôt qu'en ZIP : un ZIP ne permet pas de récupérer les mises à jour (`git pull`) ni de pousser votre travail.

### macOS : base de données capricieuse ? Branche `sqlite`

Si PostgreSQL pose problème (conteneur qui redémarre en boucle, volume corrompu, puce Apple Silicon...), utilisez la branche `sqlite` :

```bash
git checkout sqlite
docker compose down -v      # repart de zéro
docker compose up
```

Sur cette branche, la base est un simple fichier SQLite géré par l'API : il n'y a plus de service `database`. Tout le reste est identique (RabbitMQ, Mailpit, front, CI).
⚠️ **Choisissez une branche et restez-y** : les migrations Doctrine ne sont pas compatibles entre PostgreSQL et SQLite. Pour changer de branche, repartez de zéro avec `docker compose down -v`.

### Ports déjà utilisés ?

Copiez `.env.example` en `.env` (à la racine) et changez les ports concernés.
Si vous changez `FRONT_PORT` et que vous utilisez Stripe, ajoutez aussi `FRONT_URL=http://localhost:<port>` dans `api/.env.local` (adresse de retour après le paiement).

---

## Architecture

```mermaid
flowchart LR
    B[Navigateur] -->|:4200| F[front<br/>Angular dev server]
    F -->|proxy /api| A[api<br/>Symfony + API Platform<br/>FrankenPHP]
    A --> DB[(database<br/>PostgreSQL)]
    A -->|dépose des messages| Q[[rabbitmq]]
    Q --> W[worker<br/>messenger:consume]
    W -->|SMTP| M[mailpit]
    W --> DB
    S[Stripe] -.->|webhook, via stripe CLI<br/>profil "stripe"| A
```

- **front** : en dev, le serveur Angular relaie `/api/*` vers l'API ([proxy.conf.js](front/proxy.conf.js)), donc pas de souci de CORS.
- **api** : FrankenPHP = serveur web + PHP dans un seul conteneur. Le code est monté depuis `./api`, et les modifications sont prises en compte sans redémarrage.
- **worker** : même image que l'API. Il traite les messages asynchrones (mails, futurs billets PDF...) et redémarre automatiquement s'il plante.
- **Authentification** : `POST /api/login` renvoie un JWT. Le front le stocke et l'[intercepteur](front/src/app/core/auth.interceptor.ts) l'ajoute à chaque appel `/api`. En cas de 401, retour à la page de connexion.

### Où est quoi

```
api/
  src/Entity/Event.php            seule entité métier (+ règles d'accès API Platform)
  src/Entity/User.php             utilisateur (non exposé dans l'API)
  src/Command/SeedCommand.php     données de démo (app:seed)
  src/Command/MailTestCommand.php test de la chaîne mail asynchrone
  src/Controller/HealthController.php   /health : à enrichir (robustesse)
  config/packages/security.yaml   firewalls JWT
  config/packages/messenger.yaml  files async / failed, routage des messages
  migrations/                     migrations Doctrine
  tests/Api/                      tests d'API (exemple à imiter)
front/
  src/app/core/                   AuthService, intercepteur JWT, guard
  src/app/events/                 liste des événements
  src/app/login/                  page de connexion
e2e/                              test de bout en bout (Playwright)
docs/tickets/                     ce que vous devez construire
.github/workflows/ci.yml          pipeline CI
compose.yaml                      tous les services
```

---

## Raccourcis `make`

Un [Makefile](Makefile) regroupe les commandes courantes. Tapez `make` pour la liste complète.

```bash
make up                                  # démarre tout et affiche les URL
make down                                # arrête (les données sont conservées)
make reset                               # ⚠ repart de zéro (base comprise)
make logs s=worker                       # logs d'un service
make entity n=Registration               # crée / modifie une entité
make migration && make migrate           # génère puis applique une migration
make component n=events/event-detail     # crée un composant Angular
make require p=stripe/stripe-php         # ajoute une dépendance PHP
make test                                # tous les tests
make ci                                  # lint + tests, comme la CI
```

**`make` sous Windows** : il n'est pas installé par défaut. Deux options :
- travailler dans **WSL** (recommandé, voir plus haut) : `sudo apt install make` ;
- ou l'installer pour Git Bash : `winget install ezwinports.make`, puis lancer les commandes depuis **Git Bash** (pas PowerShell).

Sans `make`, toutes les commandes restent utilisables telles quelles (section suivante).

## Commandes utiles

Toutes les commandes PHP s'exécutent **dans le conteneur** :

```bash
docker compose exec api php bin/console              # liste des commandes Symfony
docker compose exec api php bin/console make:entity  # créer / modifier une entité
docker compose exec api php bin/console make:migration
docker compose exec api php bin/console doctrine:migrations:migrate
docker compose exec api composer require stripe/stripe-php
docker compose exec api php bin/phpunit              # tests API
docker compose exec api vendor/bin/php-cs-fixer fix  # corrige le style PHP

docker compose exec front npm test -- --watch=false  # tests front
docker compose exec front npm run lint               # lint front
docker compose exec front npm install <paquet>       # ajouter une dépendance front

docker compose exec api php bin/console app:mail:test moi@test.fr   # mail via RabbitMQ -> Mailpit
docker compose exec api php bin/console messenger:failed:show       # messages en échec
docker compose exec api tail -f var/log/dev.log                     # logs Symfony

docker compose logs -f worker      # suivre le worker
docker compose stop rabbitmq       # simuler une panne... puis observer !
docker compose down -v             # tout supprimer, base comprise (repartir de zéro)
```

**Autocomplétion dans l'IDE** : `vendor/` vit dans un volume Docker (bien plus rapide). Pour que VS Code / PhpStorm voient les classes Symfony, faites une copie locale : `docker compose cp api:/app/vendor ./api/`. Le dossier est ignoré par Git, refaites la copie après un `composer require`.

### Tester l'API à la main

Swagger UI : http://localhost:8000/api/docs. Appelez `POST /api/login`, copiez le `token`, puis cliquez sur **Authorize**.

```bash
TOKEN=$(curl -s -X POST localhost:8000/api/login -H 'Content-Type: application/json' \
  -d '{"email":"user@eventflow.test","password":"password"}' | jq -r .token)
curl -s localhost:8000/api/events -H "Authorization: Bearer $TOKEN"
```

---

## Reprise après une panne

### Billets non reçus

Une tâche planifiée envoie toutes les 5 minutes les billets confirmés ou payés qui ne sont jamais partis (événement pas encore commencé). **Il n'y a donc rien à faire** : attendez que le mail et la base soient revenus. Pour ne pas attendre :

```bash
docker compose exec api php bin/console app:send-missing-tickets
```

Les messages qui ont échoué plusieurs fois restent aussi dans la file des échecs :

```bash
docker compose exec api php bin/console messenger:failed:show            # les voir
docker compose exec api php bin/console messenger:failed:retry --force   # les rejouer, une fois la panne finie
```

Un message qui échoue encore après plusieurs reprises est supprimé de cette file ; la tâche planifiée envoie quand même le billet plus tard.

### Paiement fait, mais toujours « En attente de paiement »

Le webhook de Stripe n'est pas arrivé (relais `stripe` ou API arrêtés au moment du paiement). La place n'est pas libérée. Vérifiez que tout est redémarré, puis demandez à Stripe de renvoyer l'événement :

```bash
docker compose exec stripe stripe events list --type checkout.session.completed --limit 5   # trouver son identifiant evt_...
docker compose exec stripe stripe events resend evt_...
```

Renvoyer deux fois le même événement est sans danger : un seul billet part.

---

## Tests et CI

| | Outil | Base utilisée |
|---|---|---|
| API | PHPUnit + `ApiTestCase` d'API Platform | SQLite jetable (`var/test.db`), recréée à chaque test |
| Front | Vitest (via `ng test`) | appels HTTP simulés |
| Bout en bout | [Playwright](e2e/) | la pile Docker démarrée, avec Stripe en mode test |

La CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) lance quatre jobs à chaque push sur `main` et à chaque pull request :

1. **api** : style PHP, validation de la config Symfony et du mapping Doctrine, tests.
2. **front** : ESLint + Prettier, tests, build de production.
3. **smoke** : `docker compose up` sur une machine vierge, puis login, liste des événements, front et envoi d'un mail via RabbitMQ. **C'est exactement la démo finale.** Si ce job est vert, votre projet démarre depuis un clone propre.
4. **e2e** : après `smoke`, le test de bout en bout ci-dessous. En cas d'échec, l'image de l'écran est jointe au résultat du job.

### Test de bout en bout

Un vrai navigateur suit le parcours d'un membre : connexion, inscription à un événement payant, paiement sur la page Stripe avec la carte de test, puis réception du billet PDF par mail (vérifiée dans Mailpit).

Sur votre machine, il faut en plus [Node.js](https://nodejs.org/) 24 (la version de la CI), et la pile démarrée avec le paiement activé (voir [Paiement](#paiement-stripe-mode-test)) :

```bash
docker compose --profile stripe up -d
cd e2e
npm ci
npx playwright install chromium
npm test
```

Le test crée à chaque passage un événement `E2E <nombre>` et le paie : il reste ensuite dans votre base de développement.

Si vous avez changé les ports, indiquez les adresses avant `npm test` : `FRONT_URL` (la même que dans l'API) et `MAILPIT_URL`. Par défaut : `http://localhost:4200` et `http://localhost:8025`.

Pour la CI, ajoutez dans le dépôt GitHub (*Settings > Secrets and variables > Actions*) un secret `STRIPE_TEST_KEY` contenant une clé `sk_test_...`. Sans ce secret, le job **e2e** passe au vert **sans lancer le test**, avec un avertissement. Toute clé qui ne commence pas par `sk_test_` est refusée.

---

## Dépannage

| Symptôme | Piste |
|---|---|
| `api` reste « starting » longtemps | Premier `composer install` en cours : `docker compose logs -f api` |
| `exec docker-entrypoint: no such file` | Image construite avant la correction des fins de ligne : `docker compose build --no-cache api`, puis `docker compose up` |
| `\r: command not found` dans un script lancé à la main | Fichier converti en CRLF par l'éditeur ou par Git : `git config --global core.autocrlf input`, puis re-cloner |
| `Permission denied` sur `./bin/console` | Utilisez `php bin/console ...` (c'est ce que font le Makefile et Docker) |
| La page Angular ne se recharge pas | La détection de changements par polling peut prendre 2 s. Sinon, `docker compose restart front` |
| « Trop de tentatives » à la connexion | Attendre une minute, ou `docker compose exec api php bin/console cache:pool:clear cache.rate_limiter` |
| Les mails n'arrivent pas | `docker compose logs worker` et http://localhost:15672 (file `messages`) |
| Postgres redémarre en boucle (Mac) | Branche `sqlite`, voir plus haut |
