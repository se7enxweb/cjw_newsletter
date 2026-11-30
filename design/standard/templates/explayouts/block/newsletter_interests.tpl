{* The block "newsletter_interests" on the canvas of the layout editor (filled per subscriber when the mail is sent). *}
<div class="slb slb-newsletter-interests" data-block-id="{$block.id|wash}">
    {if $block.values.heading|ne( '' )}<h3>{$block.values.heading|wash}</h3>{/if}
    <p>{'The articles for the interests of each subscriber, filled when the mail is sent.'|i18n( 'cjw_newsletter/layout' )}</p>
</div>
