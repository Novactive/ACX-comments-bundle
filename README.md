# ACX-comments-bundle

Permet aux internautes de commenter les contenus d'un site Ibexa 4, sans créer de compte.

- Commentaires et réponses imbriquées
- Modération avant publication dans le back-office
- Choix des types de contenu commentables dans le back-office, au besoin par SiteAccess
- Récapitulatif par e-mail aux modérateurs, en option
- Purge automatique
- Interface en français et en anglais
- Anti-spam intégré, liste de mots interdits, filtre Akismet en option

**Prérequis :** Ibexa 4, PHP 7.4 ou plus, MySQL/MariaDB ou PostgreSQL.

## Installation

Toutes les commandes se lancent à la racine du projet Ibexa.

### 1. Installer le package

Déclarer le dépôt GitHub, puis installer le package :

```bash
composer config repositories.acx-comments vcs https://github.com/Novactive/ACX-comments-bundle
composer require acx/comments-bundle
```

Vérifier que cette ligne est présente dans `config/bundles.php`, sinon l'ajouter :

```php
ACX\CommentsBundle\ACXCommentsBundle::class => ['all' => true],
```

### 2. Lancer l'installation

```bash
php bin/console acx:comments:install --layout=templates/themes/standard/pagelayout.html.twig
```

Remplacer le chemin par celui du pagelayout du site. La commande :

- crée les tables, ou les complète si elles existent déjà ;
- crée `config/routes/acx_comments.yaml` ;
- ajoute le bloc de commentaires dans le template, avant `</main>`, sinon avant `<footer>` ou `</body>` ;
- publie les assets et vide le cache.

Elle peut être relancée sans risque : ce qui existe déjà n'est pas modifié. Relire ensuite le
template pour ajuster l'emplacement du bloc si besoin.

Sans `--layout`, aucun template n'est modifié. Ajouter alors ce bloc à l'endroit voulu :

```twig
{% if content is defined and content.id is defined %}
    {{ include('@ACXComments/embed.html.twig', { content_id: content.id }, with_context = false) }}
{% endif %}
```

Les écrans du back-office sont réservés au groupe de SiteAccess `admin_group`. Si le vôtre
porte un autre nom, copier le contenu de
`src/Resources/config/routes.yaml` dans `config/routes/acx_comments.yaml` et l'y adapter.

### 3. Régler le back-office

1. Donner les droits aux rôles concernés :

   | Policy | Donne accès à |
   |---|---|
   | `comments / moderate` | **Contenu > Commentaires** |
   | `comments / configure` | **Admin > Réglages des commentaires** |

2. Dans **Admin > Réglages des commentaires**, cocher les types de contenu commentables, puis
   enregistrer. Avant le premier enregistrement, seul `article` est actif. Si le projet a
   plusieurs SiteAccess, un sélecteur permet de donner à l'un d'eux ses propres réglages ;
   les autres suivent le réglage commun.

### 4. Activer les tâches planifiées

Le bundle ajoute deux tâches au cron d'Ibexa. Elles s'exécutent si `ibexa:cron:run` est déjà
planifié sur le serveur. Sinon, l'ajouter à la crontab :

```
* * * * * cd /chemin/du/projet && php bin/console ibexa:cron:run --quiet --env=prod
```

| Commande | Quand | Effet |
|---|---|---|
| `acx:comments:purge` | 3 h 17 | Supprime les commentaires des contenus supprimés et les indésirables de plus de 30 jours |
| `acx:comments:notify` | 8 h | Envoie le récapitulatif, si des destinataires sont configurés |

Les deux se lancent aussi à la main. `acx:comments:purge --dry-run` compte sans rien supprimer.
Les commentaires d'un contenu à la corbeille sont conservés tant qu'elle n'est pas vidée.

### 5. Vérifier

1. Ouvrir un contenu d'un type activé et envoyer un commentaire : il apparaît « en attente de
   modération », pour vous seul.
2. Le publier dans **Contenu > Commentaires**.
3. Recharger la page dans une fenêtre de navigation privée : il est visible.

## Mots interdits

Dans **Admin > Réglages des commentaires**, saisir un mot ou une expression par ligne. Si le site
public a plusieurs SiteAccess, un sélecteur s'affiche en haut de l'écran : y laisser « Tous
(réglage commun) », car la liste est commune à tous.

Choisir ensuite ce qui se passe quand un message contient un de ces mots :

- **Refuser l'envoi** (par défaut) : l'internaute est invité à modifier son message ;
- **Classer dans les indésirables :** l'internaute n'est pas prévenu et un modérateur décide. Le
  message n'est pas transmis à Akismet. Comme tout indésirable, il est supprimé après 30 jours
  s'il n'est pas publié avant (durée réglable, voir « Conservation des indésirables »).

Le filtre porte sur le message, pas sur le nom ni le site web. Il ignore les majuscules et les
accents, et ne détecte que les mots entiers : `casino` ne bloque pas « casinos », `casino*` si.
Une liste vide désactive le filtre. Les commentaires déjà enregistrés ne sont pas réexaminés.

## Options

Elles se règlent dans `config/packages/acx_comments.yaml`, à créer. Vider le cache ensuite.

### Notification des modérateurs

```yaml
acx_comments:
    notifications:
        recipients: [moderation@example.com]
        sender: site@example.com
        moderation_url: 'https://www.example.com/admin/comments/moderation'
        locale: fr
```

Un seul e-mail par jour, et seulement s'il y a des commentaires en attente. Symfony Mailer doit
être configuré (`MAILER_DSN`).

### Conservation des indésirables

```yaml
acx_comments:
    spam_retention_days: 30
```

### Akismet

Sans clé, le filtre est désactivé et rien n'est transmis. Pour l'activer, ajouter la clé dans
`.env.local` :

```
AKISMET_API_KEY=votre_cle
```

Puis, dans `config/packages/acx_comments.yaml` :

```yaml
acx_comments:
    akismet:
        api_key: '%env(string:default::AKISMET_API_KEY)%'
        test_mode: false   # true hors production
```

Pour tester, envoyer un commentaire avec l'e-mail `akismet-guaranteed-spam@example.com` : il doit
arriver dans la section « Indésirables » de la modération. Si Akismet ne répond pas ou si la clé
est invalide, les commentaires suivent la modération normale et l'erreur est écrite dans les logs.

Quand un modérateur publie un indésirable, l'erreur est signalée à Akismet. Pour cela, l'IP et le
navigateur de l'internaute sont conservés avec l'indésirable, puis effacés dès sa publication,
sa suppression ou sa purge.

### Traductions

Les textes sont dans `src/Resources/translations`. Pour ajouter une langue, copier
`acx_comments.en.yaml` en `acx_comments.<langue>.yaml` dans le dossier `translations` du projet.

### Couleur

Dans le CSS du site :

```css
section.comments { --comments-accent: #0077b3; }
```

### Limite d'envoi

5 commentaires par adresse IP toutes les 10 minutes. Pour la changer, dans
`config/packages/acx_comments.yaml` :

```yaml
framework:
    rate_limiter:
        acx_comments:
            policy: sliding_window
            limit: 10
            interval: '10 minutes'
```

## Avant la mise en production

- **Proxy ou Varnish :** configurer `trusted_proxies` dans Symfony. Sans cela, tous les
  internautes partagent la même limite d'envoi.
- **RGPD :** indiquer dans la politique de confidentialité la collecte du nom et de l'e-mail, et
  leur durée de conservation. L'e-mail n'est visible que des modérateurs. Avec Akismet, signaler
  aussi près du formulaire que l'IP, le navigateur, le nom, l'e-mail, le site et le message lui
  sont transmis.

## Bon à savoir

- Les commentaires d'un contenu sont partagés entre ses langues et ses SiteAccess.
- Les commentaires publiés ne sont jamais purgés tant que leur contenu existe.
- Les messages des commandes console sont en français.

## Licence

[MIT](LICENSE)
