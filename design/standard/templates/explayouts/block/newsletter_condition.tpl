{* The block "newsletter_condition" on the canvas of the layout editor: its condition (its blocks are drawn by the editor). *}
<div class="slb slb-newsletter-condition" data-block-id="{$block.id|wash}">
    <p>{'Shown only to subscribers who match: %condition'|i18n( 'cjw_newsletter/layout',, hash( '%condition', $block.values.description ) )|wash}</p>
</div>
