{* The warnings of the mail check of a layout edition (a list; nothing when there are none). Parameters: warnings
   (CjwNewsletterLayoutCheck::check()), open_url (the address that opens the layout editor). *}
{if $warnings|count}
<ul class="nl-layout-warnings">
{foreach $warnings as $warning}
    <li><span class="nl-pill is-warn">{'warning'|i18n( 'cjw_newsletter/layout' )}</span>
        {if $warning.block_id|gt( 0 )}<a href={$open_url|ezurl}>{'Block %id'|i18n( 'cjw_newsletter/layout',, hash( '%id', $warning.block_id ) )}</a>: {/if}{$warning.message|wash}</li>
{/foreach}
</ul>
{/if}
