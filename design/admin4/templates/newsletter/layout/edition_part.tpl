{* The layout part of an edition's window, admin4: whether the edition is composed of blocks, the state of its layout,
   and the actions (compose, edit, mail check, detach) for a user who may edit it. Nothing where explayouts with mail
   layouts is not active. Same data and actions as design/standard/templates/newsletter/layout/edition_part.tpl.
   Parameter: node_id *}
{def $info = fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )}
{if $info.available}
{def $i18n = 'cjw_newsletter/layout'}
<div class="a4-toolbar cjwnl-layout-edition" role="group" aria-label="{'Layout'|i18n( $i18n )|wash}">
    <span class="a4-label">{'Layout'|i18n( $i18n )}</span>
    {if $info.is_layout}
        <span class="a4-badge is-info">{'Composed of blocks'|i18n( $i18n )}</span>
        {if $info.published|not}<span class="a4-badge is-warn">{'never published'|i18n( $i18n )}</span>
        {elseif $info.newer_draft}<span class="a4-badge is-warn">{'unpublished changes'|i18n( $i18n )}</span>
        {else}<span class="a4-badge is-ok">{'published'|i18n( $i18n )}</span>{/if}
        {if $info.can_edit}
        <a class="a4-btn a4-btn-small a4-btn-primary" href={concat( 'newsletter/layout/open/', $info.object_id )|ezurl}>{'Edit layout'|i18n( $i18n )}</a>
        <a class="a4-btn a4-btn-small" href={concat( 'newsletter/layout/check/', $info.object_id )|ezurl}>{'Mail check'|i18n( $i18n )}</a>
        {if $info.has_send|not}
        <form class="cjwnl-a4-inline-form" method="post" action={concat( 'newsletter/layout/detach/', $info.object_id )|ezurl}>
            <button class="a4-btn a4-btn-small a4-btn-ghost" type="submit" name="DetachButton" value="{'Detach layout'|i18n( $i18n )|wash}">{'Detach layout'|i18n( $i18n )|wash}</button>
        </form>
        {/if}
        {/if}
    {else}
        <span class="a4-badge">{'Rendered by the skin'|i18n( $i18n )}</span>
        {if $info.can_edit}
        <form class="cjwnl-a4-inline-form" method="post" action={concat( 'newsletter/layout/compose/', $info.object_id )|ezurl}>
            <button class="a4-btn a4-btn-small a4-btn-primary" type="submit" name="ComposeButton" value="{'Compose with blocks'|i18n( $i18n )|wash}"><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span>{'Compose with blocks'|i18n( $i18n )|wash}</button>
        </form>
        {/if}
    {/if}
</div>
{undef $i18n}
{/if}
{undef $info}
