# The newsletter on the Exponential API contract (feature set newsletter)

From cjw_newsletter 5.2.1 the newsletter sign-up is the feature set `newsletter` of the Exponential API contract
(the operation catalogue of the kernel, `doc/eng-us/headless/feature-sets.md` there). It is one contract: the same
definition gives the GraphQL fields, the REST routes, the OpenAPI 3.1 document, the SDL and the schema hash.

## What stays the same

The GraphQL fields keep the names, arguments, types, nullability, answers and error codes they had (doc/graphql.md):

| GraphQL | REST | What |
|---|---|---|
| `Query.newsletterLists: [NewsletterList!]!` | `GET /api/content/v1/newsletter/lists` | the lists offered for sign-up, with the consent text |
| `Mutation.newsletterSubscribe(email, lists, consentVersion, interestIds, salutation, firstName, lastName): NewsletterSignupPayload` | `POST /api/content/v1/newsletter/subscribe` | double opt-in sign-up; the same answer for every address |
| `Mutation.newsletterConfirm(hash): NewsletterConfirmPayload` | `POST /api/content/v1/newsletter/confirm` | the confirmation link of the opt-in mail |
| `Mutation.newsletterUnsubscribe(hash): NewsletterUnsubscribePayload` | `POST /api/content/v1/newsletter/unsubscribe` | the unsubscribe link of a newsletter |

The types `NewsletterList`, `NewsletterOutputFormat`, `NewsletterInterest`, `NewsletterConsent`, the input type
`NewsletterListChoice`, the enum `NewsletterSignupStatus` and the three payloads print as before. A front end needs no
change, and generated clients keep their types. The rules are those of doc/graphql.md: public lists only
(`[GraphQLSettings] PublicListList[]`), a consent text, the policies `newsletter/subscribe`, `newsletter/configure` and
`newsletter/unsubscribe`, mutations switched on (`graphql.ini MutationsEnabled`), the limits per caller and address,
the audit without the address.

Proven: `tests/cjwNewsletterApiOperationsTest.php` compares the fields and every `Newsletter*` type of both
definitions and sends the same requests to both (the same JSON, the same audit); on a sandbox the anonymous flow
(lists, subscribe, confirm, unsubscribe, and the refusals) answered byte for byte the same before and after the
update.

## What is new

- The REST routes above. REST signs in by a header only (an API key or an OAuth token), never by a session cookie, so
  the form token of the GraphQL session rule does not apply. A refusal is `application/problem+json`:

  | HTTP | `code` | GraphQL `extensions.code` | When |
  |---|---|---|---|
  | 400 | `bad_request` | `BAD_USER_INPUT` | a list that is not public, a consent version that is not the current one, an interest or format the list does not offer |
  | 403 | `forbidden` / `insufficient_scope` | `FORBIDDEN` | no policy, an API key without `graphql:write` for a mutation |
  | 404 | `not_found` | `NOT_FOUND` | a link that is not valid (any more) |
  | 422 | `invalid` | `VALIDATION` | the body does not fit the input schema (REST only; GraphQL checks types itself) |
  | 429 | `rate_limited` | `RATE_LIMITED` | over a limit of `[GraphQLSettings]` |
  | 503 | `disabled` | `DISABLED` | mutations are switched off in the siteaccess |

- The operations are listed in `/api/content/v1/operations` and in the OpenAPI document (`exp:api:openapi:export`);
  `@exponentialcms/api` has a module per set.
- One difference for API keys: a key without `graphql:write` is refused by the catalogue before the newsletter's own
  check, with the message of the catalogue ("The API key does not have the scope graphql:write this operation
  needs."); the code stays `FORBIDDEN`.

## Switching it on

`settings/rest.ini.append.php` of the extension registers the provider and switches the set on:

```ini
[ApiOperationSettings]
ProviderList[]=CjwNewsletterApiOperations
EnabledSetList[]=newsletter
```

The newsletter keeps its own switch: nothing is served until `cjw_newsletter.ini [GraphQLSettings] PublicListList[]`
names a list, as before (and then not even the kernel's list of operations comes with it unless another set is on).
A siteaccess that empties `EnabledSetList[]` names `newsletter` again. The REST routes answer where the content API
is on (`rest.ini [ContentApiSettings] Enabled`, by default with the GraphQL API).

## Kernels

- With the operation catalogue that serves fields of an extension (Exponential with `expApiOperationCall::$context`):
  the set serves the fields, and the hand-written schema extension `CjwNewsletterGraphQLExtension` steps aside
  (`isAvailable()` is false), so nothing is defined twice.
- Without it (Exponential 6.0.15 as released): the set is not loaded and the hand-written fields serve as before.
  They are removed in the release that requires a kernel with the catalogue.

## Tests

```bash
php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterApiOperationsTest.php   # no database
php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterGraphQLLiveTest.php     # the resolvers, live
```
