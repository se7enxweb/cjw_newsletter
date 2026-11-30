<?php /* #?ini charset="utf-8"?

# The "Newsletter tone" field action of expai on the text fields of newsletter editions and articles. Read only where
# the extension expai is active; elsewhere this file has no effect.
#
# The Instruction below is the site's newsletter tone guide: the field action, the subject proposals and the AI
# review of the send form all use it. A site sets its own tone in settings/override/expai.ini.append.php:
#   [FieldAction_preset_newsletter_tone]
#   Instruction=Informal, addressing the reader directly. Keep every fact, link and placeholder as it is.

[EditPresets]
Presets[]=newsletter_tone

[Presets]
Class_cjw_newsletter_edition[newsletter_tone]=short_description,description
Class_cjw_newsletter_article[newsletter_tone]=short_description

[FieldAction_preset_newsletter_tone]
Label=Newsletter tone
Handler=expAiPromptFieldAction
Datatypes[]=eztext
Datatypes[]=ezxmltext
Input=none
Instruction=Rewrite this text in the tone of the newsletter: friendly, clear and direct, in the language of the content. Keep every fact, name, number and link, and keep placeholders such as [[first_name]] or #_hash_unsubscribe_# exactly as they are.

*/ ?>
