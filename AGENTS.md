# AGENTS.md

Notes for anyone changing the newsletter administration in admin4. User documentation is in `doc/admin4.md`.

## Buttons in the admin4 templates

- A button is a `<button class="a4-btn …">`, never an `<input class="a4-btn">`. The test
  `tests/cjwNewsletterAdmin4Test.php` (A4-07) fails on an `<input>` styled as a button.
- An action button carries the Bootstrap icon of its function, in front of the label:
  `<span class="a4-icon a4-bi-NAME" aria-hidden="true"></span>`. The same function uses the same icon everywhere; the
  table of actions and icons is in `doc/eng-us/bc/6.0/admin4-styling.md` ("Icons for actions"). Only icons that the kernel's `components.css` defines (`.a4-bi-NAME`) can be used; test A4-06 checks this. A button with no row in the table has no icon.
- A `<button>` posts the same `name=value` pair as the `<input type="submit">` it replaces. Keep `name`, `value`,
  `form`, `disabled` and the `data-*` attributes of the old element.

## The submit-fields test and its fixture

`tests/cjwNewsletterAdmin4SubmitFieldsTest.php` compares, per admin4 template, every control that submits a form
(name, value expression, `form`, `disabled`, `data-*` names, in source order) with the record in
`tests/fixtures/admin4-submit-fields.json`. The element (`<input>` or `<button>`) is ignored, so turning an input into
a button passes, and a renamed, dropped or added submit field fails.

```bash
php vendor/bin/phpunit extension/cjw_newsletter/tests/cjwNewsletterAdmin4SubmitFieldsTest.php
```

Update `admin4-submit-fields.json` only when a form really changes: a new template (the failure of
`testFixtureIsComplete` prints the JSON to record), or a deliberate change of a field name or value. Never update it to
make a failure go away after a markup change; a failure then means the form posts something different.
