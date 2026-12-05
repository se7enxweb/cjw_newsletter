# Der Newsletter im Exponential-API-Vertrag (Funktionsbereich newsletter)

Ab cjw_newsletter 5.2.1 ist die Newsletter-Anmeldung der Funktionsbereich `newsletter` des Exponential-API-Vertrags
(der Operationskatalog des Kernels, dort `doc/ger-de/headless/funktionsbereiche.md`). Es ist ein Vertrag: dieselbe
Definition ergibt die GraphQL-Felder, die REST-Routen, das OpenAPI-3.1-Dokument, die SDL und den Schema-Hash.

## Was gleich bleibt

Die GraphQL-Felder behalten ihre Namen, Argumente, Typen, Null-Barkeit, Antworten und Fehlercodes (doc/graphql.md):

| GraphQL | REST | Was |
|---|---|---|
| `Query.newsletterLists: [NewsletterList!]!` | `GET /api/content/v1/newsletter/lists` | die Listen zur Anmeldung, mit dem Einwilligungstext |
| `Mutation.newsletterSubscribe(email, lists, consentVersion, interestIds, salutation, firstName, lastName): NewsletterSignupPayload` | `POST /api/content/v1/newsletter/subscribe` | Anmeldung mit Double-Opt-in; dieselbe Antwort für jede Adresse |
| `Mutation.newsletterConfirm(hash): NewsletterConfirmPayload` | `POST /api/content/v1/newsletter/confirm` | der Bestätigungslink der Opt-in-Mail |
| `Mutation.newsletterUnsubscribe(hash): NewsletterUnsubscribePayload` | `POST /api/content/v1/newsletter/unsubscribe` | der Abmeldelink eines Newsletters |

Die Typen `NewsletterList`, `NewsletterOutputFormat`, `NewsletterInterest`, `NewsletterConsent`, der Eingabetyp
`NewsletterListChoice`, das Enum `NewsletterSignupStatus` und die drei Payloads sehen aus wie bisher. Ein Frontend
braucht keine Änderung, generierte Clients behalten ihre Typen. Es gelten die Regeln aus doc/graphql.md: nur
öffentliche Listen (`[GraphQLSettings] PublicListList[]`), ein Einwilligungstext, die Rechte `newsletter/subscribe`,
`newsletter/configure` und `newsletter/unsubscribe`, eingeschaltete Mutationen (`graphql.ini MutationsEnabled`), die
Limits pro Aufrufer und Adresse, das Audit ohne Adresse.

Belegt: `tests/cjwNewsletterApiOperationsTest.php` vergleicht die Felder und jeden `Newsletter*`-Typ beider
Definitionen und schickt beiden dieselben Anfragen (dasselbe JSON, dasselbe Audit); in einer Sandbox lieferte der
anonyme Ablauf (Listen, Anmelden, Bestätigen, Abmelden und die Ablehnungen) vor und nach dem Update Byte für Byte
dieselben Antworten.

## Was neu ist

- Die REST-Routen oben. REST meldet nur über einen Header an (API-Schlüssel oder OAuth-Token), nie über ein
  Sitzungs-Cookie; die Formular-Token-Regel der GraphQL-Sitzung gilt dort also nicht. Eine Ablehnung ist
  `application/problem+json`:

  | HTTP | `code` | GraphQL `extensions.code` | Wann |
  |---|---|---|---|
  | 400 | `bad_request` | `BAD_USER_INPUT` | eine nicht öffentliche Liste, eine veraltete Einwilligungsversion, ein Interesse oder Format, das die Liste nicht anbietet |
  | 403 | `forbidden` / `insufficient_scope` | `FORBIDDEN` | kein Recht, ein API-Schlüssel ohne `graphql:write` bei einer Mutation |
  | 404 | `not_found` | `NOT_FOUND` | ein Link, der nicht (mehr) gültig ist |
  | 422 | `invalid` | `VALIDATION` | der Body passt nicht zum Eingabe-Schema (nur REST; GraphQL prüft Typen selbst) |
  | 429 | `rate_limited` | `RATE_LIMITED` | über einem Limit aus `[GraphQLSettings]` |
  | 503 | `disabled` | `DISABLED` | Mutationen sind im Siteaccess ausgeschaltet |

- Die Operationen stehen in `/api/content/v1/operations` und im OpenAPI-Dokument (`exp:api:openapi:export`);
  `@exponentialcms/api` hat ein Modul pro Bereich.
- Ein Unterschied bei API-Schlüsseln: Ein Schlüssel ohne `graphql:write` wird vom Katalog vor der Prüfung des
  Newsletters abgelehnt, mit der Meldung des Katalogs; der Code bleibt `FORBIDDEN`.

## Archiv, Einstellungen und Statistik (5.2.2)

Diese Operationen gibt es nur im Katalog (vor ihnen gab es kein handgeschriebenes GraphQL-Feld):

| GraphQL | REST | Was |
|---|---|---|
| `Query.newsletterEditions(listId, limit, offset): NewsletterEditionPage` | `GET /api/content/v1/newsletter/editions` | die an öffentliche Listen versandten Ausgaben, neueste zuerst: `sendId`, `editionId`, `listId`, `listName`, `subject`, `sent`, `archiveUrl` (die Webversion, `newsletter/archive`) |
| `Query.newsletterPreferences(hash): NewsletterPreferences` | `GET /api/content/v1/newsletter/preferences/{hash}` | die Auswahl eines Abonnenten über den Hash des Konfigurationslinks jedes Newsletters: Adresse maskiert, bestätigt, Anrede und Namen, die Abonnements der öffentlichen Listen (Status, Ausgabeformate), angebotene und gewählte Interessen; Lesen ändert nichts |
| `Mutation.newsletterPreferencesSet(hash, lists, interestIds, salutation, firstName, lastName): NewsletterPreferences` | `POST /api/content/v1/newsletter/preferences` | sie ändern, wie die Seite `newsletter/configure` es tut |
| `Query.newsletterStats(limit, offset): NewsletterStatsPage` | `GET /api/content/v1/newsletter/stats` | Redaktion: die Versände mit ihren Zahlen, neueste zuerst |
| `Query.newsletterStatsSend(sendId): NewsletterSendStats` | `GET /api/content/v1/newsletter/stats/{sendId}` | Redaktion: ein Versand mit seinen Links |

- **Ausgaben**: nur abgeschlossene E-Mail-Versände an Listen aus `PublicListList[]`, die der Aufrufer lesen darf, von
  Ausgaben, die er lesen darf, und nur mit `newsletter/archive`; ohne sie ist die Seite leer.
- **Einstellungen**: brauchen `newsletter/configure` und sind pro Aufrufer begrenzt wie die Bestätigungs- und
  Abmeldelinks; ein unbekannter, gesperrter oder entfernter Abonnent ergibt `NOT_FOUND`. `newsletterPreferencesSet`
  geht durch den Code der Konfigurationsseite (`CjwNewsletterSubscription::createSubscriptionByArray()`, Kontext
  `configure`): `lists` ist jede öffentliche Liste, die der Abonnent will (ein leeres Array beendet alle), eine nicht
  genannte öffentliche Liste beendet der Abonnent, eine nicht öffentliche Liste wird nie berührt; ein unbestätigter
  Abonnent wird zuerst bestätigt, wie beim ersten Besuch der Konfigurationsseite. `interestIds` wählt unter den
  Interessen der abonnierten Listen (null lässt sie). Eine nicht öffentliche Liste ergibt `BAD_USER_INPUT`, und nichts
  wird gespeichert. Die Mutation folgt den Mutationsregeln des Bereichs (POST, `graphql:write` für einen Schlüssel,
  das Formular-Token für eine Sitzung).
- **Statistik**: `newsletter/statistics`, nie für eine öffentliche Anfrage; Summen aus
  `CjwNewsletterStatisticsReport` (versandt, zugestellt, zurückgewiesen, Öffnungen, Klicks, eindeutige Zahlen, Quoten
  in Prozent, Abmeldungen, Links): nie eine Person.

## Einschalten

`settings/rest.ini.append.php` der Erweiterung meldet den Anbieter an und schaltet den Bereich ein:

```ini
[ApiOperationSettings]
ProviderList[]=CjwNewsletterApiOperations
EnabledSetList[]=newsletter
```

Der Newsletter behält seinen eigenen Schalter: Nichts wird ausgeliefert, solange
`cjw_newsletter.ini [GraphQLSettings] PublicListList[]` keine Liste nennt, wie bisher (und dann kommt auch die
Operationsliste des Kernels nicht mit, solange kein anderer Bereich an ist). Ein Siteaccess, der `EnabledSetList[]`
leert, nennt `newsletter` wieder. Die REST-Routen antworten dort, wo die Content-API an ist
(`rest.ini [ContentApiSettings] Enabled`, standardmäßig mit der GraphQL-API).

## Kernel

- Mit dem Operationskatalog, der Felder einer Erweiterung ausliefert (Exponential mit `expApiOperationCall::$context`):
  Der Bereich liefert die Felder, die handgeschriebene Schema-Erweiterung `CjwNewsletterGraphQLExtension` tritt zurück
  (`isAvailable()` ist falsch), so dass nichts doppelt definiert ist.
- Ohne ihn (Exponential 6.0.15 wie veröffentlicht): Der Bereich wird nicht geladen, die handgeschriebenen Felder
  arbeiten wie bisher. Sie entfallen mit dem Release, das einen Kernel mit Katalog voraussetzt.

## Tests

```bash
php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterApiOperationsTest.php   # ohne Datenbank
php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterGraphQLLiveTest.php     # die Resolver, live
```
