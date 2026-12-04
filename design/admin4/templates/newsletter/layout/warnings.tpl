{* The warnings of the mail check of a layout edition, admin4 (a table; nothing when there are none). Same data as
   design/standard/templates/newsletter/layout/warnings.tpl. Parameters: warnings, open_url. *}
{if $warnings|count}
<div class="a4-table-wrap"><table class="a4-table cjwnl-layout-warnings">
    <thead><tr><th scope="col">{'Warning'|i18n( 'cjw_newsletter/layout' )}</th><th scope="col">{'Where'|i18n( 'cjw_newsletter/layout' )}</th></tr></thead>
    <tbody>
    {foreach $warnings as $warning}
    <tr>
        <td><span class="a4-badge is-warn">{'warning'|i18n( 'cjw_newsletter/layout' )}</span> {$warning.message|wash}</td>
        <td>{if $warning.block_id|gt( 0 )}<a href={$open_url|ezurl}>{'Block %id'|i18n( 'cjw_newsletter/layout',, hash( '%id', $warning.block_id ) )}</a>{else}<span class="a4-meta">{'the whole mail'|i18n( 'cjw_newsletter/layout' )}</span>{/if}</td>
    </tr>
    {/foreach}
    </tbody>
</table></div>
{/if}
