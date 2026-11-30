# AI assist on the send form

Since cjw_newsletter 5.1.0 the send form of an edition (`newsletter/send/<edition node>`) has a **Copy check** part:

- the **copy check**: rule checks of the edition as it will be sent; no AI, it works on every site;
- **subject proposals** for the A/B subject test, from the site's AI service;
- an **AI review** of the edition's text (spelling, grammar, tone, spam-prone and unclear wording);
- the **Newsletter tone** action on the text fields of editions and articles in the edit form.

The AI parts use the extension **expai** (Exponential Intelligence) under all of its rules: master switch,
permissions, model permission, data policy, limits and usage log. Without expai, or with expai switched off, no AI
control is shown and nothing fails; the copy check still runs.

## Requirements of the AI parts

All of these must hold, else the send form shows no AI control and a request made anyway is refused with a message:

1. expai is installed and active (`ActiveExtensions[]=expai`).
2. expai's master switch is on for the siteaccess: `[AISettings] Enabled=true` of `expai.ini` (off by default), and
   the siteaccess is not in `DisabledSiteAccesses[]`.
3. `[AiAssistSettings] Enabled=enabled` of `cjw_newsletter.ini` (the default).
4. The editor has the policies `newsletter/send` (the send form and the view `newsletter/ai_assist`), `expai/write`
   and may use the model (`expai/model_use`, or the site default model).
5. Per request: the model fits expai's web budget, and expai's data policy allows the edition's content to go to the
   model's provider. A refusal of the data policy is shown as "The AI service may not be used for this edition".

Every request is in expai's usage log with the action `newsletter:subjects` or `newsletter:review` and the edition's
node.

## What is sent, and what never is

A request carries the edition's own content as rendered for the send **before** any subscriber's values are put in
(the raw output of the list's skin): the subject and the text version (the HTML version converted to text when there
is no text version), with placeholders such as `[[first_name]]`, `[[unsubscribe_url]]` or `#_hash_unsubscribe_#`
and the condition markers left as they are; the list's name; the language; the site's tone guide. The instructions
tell the model to keep placeholders unchanged.

Never sent: an address, a name or any other field of a subscriber, a subscription, an interest, a segment, a
statistic or a list member. The request is built by `CjwNewsletterAiInput` from
`CjwNewsletterEdition::getOutputRaw()` only; the tests check that a subscriber's address, names, custom data and
hashes do not reach the AI service.

The text is cut at `[AiAssistSettings] MaxInputCharacters` (default 20000); a review of a longer edition covers the
start and says so.

## Subject proposals

**Propose subjects** asks the AI service for `ProposalCount` proposals (default 5), aimed at the recommended subject
length of the copy check. Each proposal is one line of at most 255 characters (the limit of a tested subject);
empty ones and duplicates are dropped. The proposals are listed with the mark **AI — check**; none is used by
itself.

**Use** puts a proposal into the first empty subject variant (B, C, ...) of the A/B test and switches the test on. A
subject the editor typed is never replaced; when every variant holds text, Use is unavailable with a hint to empty
one. Variant A (the edition's own subject) is never touched: it is the edition's title, edited in the edit form.

When the send is made, a variant whose subject is byte for byte a proposal the editor received for this edition is
stored with origin `ai` (`cjwnl_ab_variant.origin`) and shown as **AI proposal** in the A/B report; a typed subject,
or a proposal changed in any way, is stored as `person`. The proposals are kept in the editor's session (the last 20
per edition) until the send is made. The A/B test itself and its winner rule are unchanged.

## Copy check

The copy check runs on the edition as it will be sent, in each output format of the list, in the list's main
language. It needs no AI. Each finding names the check, the output format and the place. With no finding the form
says that the copy check found nothing.

| Check id | Finding | Setting (`[CopyCheckSettings]`) |
|---|---|---|
| `subject_length` | The subject (placeholders counted as written) is longer than recommended | `SubjectRecommendedLength=60` |
| `preheader` | The element with the preheader class is missing, empty or longer than recommended; no check when the class is empty | `PreheaderClass=`, `PreheaderRecommendedLength=100` |
| `unsubscribe_link` | None of `#_hash_unsubscribe_#`, `[[unsubscribe_url]]`, `[[manage_url]]`, `newsletter/unsubscribe/` in the bodies of a format | — |
| `required_text` | A configured text (e.g. the imprint) is missing in a body (case-insensitive) | `RequiredText[]` |
| `image_alt` | An image without `alt` attribute; `alt=""` (a decorative image) is fine | — |
| `empty_link` | A link without `href`, with an empty one or `#` | — |
| `broken_link` | A link the site's link check found not valid, with the time it was last checked | — |
| `unchecked_link` | A link the link check has not checked yet (a note, not a warning); placeholder links, `mailto:` and `tel:` are skipped | — |
| `subject_caps` | The letters of the subject are mostly capitals | `CapitalsShare=0.6` |
| `subject_exclamation` | More exclamation marks than allowed | `MaxExclamationMarks=1` |
| `image_only` | The HTML version has images and less text than the minimum | `MinTextCharacters=200` |
| `unchecked_ai` | A text field of the edition or of one of its articles still carries expai's "AI — check" mark | — |

The link state is what the site's link check cronjob (`cronjobs/linkcheck.php`, table `ezurl`) last found; the send
form makes no HTTP request. `unchecked_ai` needs expai's field provenance (`expAiFieldProvenance`); where expai
does not record it, that check is left out and every other check runs.

Because conditions and interest blocks are not resolved, the check sees all conditional parts at once, the safe side
for a check before sending.

**Warnings, not a gate.** Every finding is a warning and does not stop the send. An administrator can name checks
whose findings stop it: `BlockingChecks[]=unsubscribe_link` (any check id of the table). The send form then refuses
to make the send and names the finding. **A test send is never stopped** by the copy check. The AI review never
stops a send. `[CopyCheckSettings] Enabled=disabled` removes the copy check.

## AI review

**Review the text** sends the text of the chosen language (default the list's main language; offered are the
languages the edition is rendered in) and lists findings of the kinds spelling, grammar, tone, spam-prone wording
and unclear wording, each with the passage (at most 200 characters) and a suggestion, at most 50. They are shown
as coming from the AI service. Nothing is written into the edition and nothing is stored; the request is in expai's
usage log.

## Newsletter tone

`settings/expai.ini.append.php` of this extension adds the expai preset **Newsletter tone** to the edit form:
`short_description` and `description` of `cjw_newsletter_edition`, `short_description` of `cjw_newsletter_article`.
Like every expai field action it only fills the form; nothing is stored until the editor stores the draft, and the
text carries expai's "AI — check" mark until a person edits it or marks it as checked. The copy check reports such
fields (`unchecked_ai`). Other classes do not get the preset.

**One tone guide.** The preset's `Instruction` is the site's newsletter tone guide; the subject proposals and the AI
review read the same text. The shipped default is neutral (friendly, clear, direct; keep facts, links and
placeholders). A site sets its own tone in one place:

```ini
# settings/override/expai.ini.append.php
[FieldAction_preset_newsletter_tone]
Instruction=Informal, addressing the reader directly. Keep every fact, link and placeholder as it is.
```

## Settings

`cjw_newsletter.ini`; a site changes them in `settings/override/cjw_newsletter.ini.append.php`.

```ini
[AiAssistSettings]
# enabled: the AI parts are offered where expai is active, switched on and allowed; disabled: never
Enabled=enabled
# an expai model alias; empty: the model expai uses for the editor
ExpaiModel=
# the subject proposals asked for at a time (1 to 20)
ProposalCount=5
# the most characters of the edition's text in one request
MaxInputCharacters=20000

[CopyCheckSettings]
Enabled=enabled
SubjectRecommendedLength=60
PreheaderClass=
PreheaderRecommendedLength=100
RequiredText[]
CapitalsShare=0.6
MaxExclamationMarks=1
MinTextCharacters=200
BlockingChecks[]
```

`Enabled=enabled` relies on expai's own switch, which is off by default. A site that wants an explicit opt-in of the
newsletter as well sets `[AiAssistSettings] Enabled=disabled` and enables it where wanted.

## For developers

- `CjwNewsletterAi::client()` gives a `CjwNewsletterAiClient`: `CjwNewsletterAiExpaiClient` where expai is active,
  else `CjwNewsletterAiNullClient`. A site without expai never loads an expai class.
- The view `newsletter/ai_assist` (POST `Command=subjects|review`, `NodeID`, `Language`; JSON
  `{ok, items, note, error}`) is `CjwNewsletterAiAssistEndpoint::handle()`. The form token of the send form goes
  along as `X-CSRF-Token`.
- The send form part is `design:newsletter/aiassist/send_form_part.tpl` (admin4 and standard), the script
  `design/standard/javascript/cjwnl_ai_assist.js` (no inline script). Fetch functions: `copy_check`, `ai_available`,
  `ai_languages`.
- `CjwNewsletterAiAssistHooks` is the extension point handler (`sendFormValidate`, `sendFormStored`).
- Recurring sends made by schedules do not pass the send form and are not checked.
