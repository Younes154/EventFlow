# Révision : ticket 0, prise en main

## Le trajet d'une requête

Exemple : afficher la liste des événements (`GET /api/events`).

1. **Navigateur** : Angular appelle `/api/events`. L'intercepteur (`front/src/app/core/auth.interceptor.ts`) ajoute l'en-tête `Authorization: Bearer <token>`.
2. **Proxy Angular** (`front/proxy.conf.js`) : le serveur de développement relaie `/api` vers Symfony. Le navigateur ne parle qu'à `localhost:4200`, donc pas de problème de CORS.
3. **Firewall JWT** (`api/config/packages/security.yaml`) : Symfony vérifie la signature et l'expiration du token, puis charge l'utilisateur. Token invalide : réponse 401.
4. **API Platform** (`api/src/Entity/Event.php`) : vérifie le droit demandé par l'opération. Lire demande `ROLE_USER`, créer demande `ROLE_ADMIN`. Droit manquant : réponse 403.
5. **Doctrine** : lit les événements dans PostgreSQL. API Platform les renvoie en JSON.

**401 ou 403 ?** 401 : on ne sait pas qui vous êtes. 403 : on le sait, mais vous n'avez pas le droit.

## Le trajet d'un mail

`app:mail:test` → file RabbitMQ `messages` → worker → Mailpit.

La commande n'envoie pas le mail : elle le dépose dans la file. C'est le worker qui l'envoie.

**Worker arrêté** : le mail attend dans RabbitMQ. Au redémarrage, le worker le traite et le mail arrive. Rien n'est perdu.

```
docker compose exec api php bin/console app:mail:test
docker compose stop worker
docker compose exec api php bin/console app:mail:test
docker compose start worker
```

À regarder pendant l'essai : la file sur http://localhost:15672 (guest / guest) et les mails sur http://localhost:8025.

## Le bug corrigé

Lancer les tests dans Docker vidait la base de développement.

- `.env.test` prévoit une base SQLite pour les tests.
- `compose.yaml` définit aussi `DATABASE_URL`, vers PostgreSQL. Une vraie variable d'environnement passe avant les fichiers `.env`.
- Les tests effacent et recréent les tables avant chaque test : ils le faisaient donc sur PostgreSQL.
- Correction : `api/phpunit.dist.xml` impose la base SQLite pendant les tests.

La CI ne le voyait pas : ses tests tournent sans Docker Compose.

## Questions d'oral

1. Pourquoi le navigateur n'a-t-il pas de problème de CORS en développement ?
2. Que contient un JWT, et pourquoi l'utilisateur ne peut-il pas se donner le rôle admin en le modifiant ?
3. Où est le mail quand le worker est arrêté ?
4. Pourquoi passer par une file plutôt qu'envoyer le mail directement ?
5. Pourquoi les tests ont-ils leur propre base ?
