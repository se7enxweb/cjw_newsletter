{* The layout part of an edition's window (cjw_newsletter_edition_windows.tpl): whether the edition is composed of
   blocks, the state of its layout, and the actions (compose, edit, mail check, detach) for a user who may edit it.
   Nothing where explayouts with mail layouts is not active. Parameter: node_id *}
{def $info = fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )}
{if $info.available}
{ezcss_require( array( 'newsletter_ui.css' ) )}
{def $i18n = 'cjw_newsletter/layout'}
<div class="block cjwnl-layout-edition">
    <label>{'Layout'|i18n( $i18n )}:</label>
    {if $info.is_layout}
        <span class="nl-pill is-info">{'Composed of blocks'|i18n( $i18n )}</span>
        {if $info.published|not}<span class="nl-pill is-warn">{'never published'|i18n( $i18n )}</span>
        {elseif $info.newer_draft}<span class="nl-pill is-warn">{'unpublished changes'|i18n( $i18n )}</span>
        {else}<span class="nl-pill is-ok">{'published'|i18n( $i18n )}</span>{/if}
        {if $info.can_edit}
        <a class="button" href={concat( 'newsletter/layout/open/', $info.object_id )|ezurl}>{'Edit layout'|i18n( $i18n )}</a>
        <a class="button" href={concat( 'newsletter/layout/check/', $info.object_id )|ezurl}>{'Mail check'|i18n( $i18n )}</a>
        {if $info.has_send|not}
        <form class="cjwnl-inline-form" method="post" action={concat( 'newsletter/layout/detach/', $info.object_id )|ezurl}>
            <input class="button" type="submit" name="DetachButton" value="{'Detach layout'|i18n( $i18n )|wash}" />
        </form>
        {/if}
        {/if}
    {else}
        <span class="nl-pill">{'Rendered by the skin'|i18n( $i18n )}</span>
        {if $info.can_edit}
        <form class="cjwnl-inline-form" method="post" action={concat( 'newsletter/layout/compose/', $info.object_id )|ezurl}>
            <input class="button" type="submit" name="ComposeButton" value="{'Compose with blocks'|i18n( $i18n )|wash}" />
        </form>
        {/if}
    {/if}
</div>
{undef $i18n}
{/if}
{undef $info}
