{* The part of layout editions in the send form ([ExtensionPointSettings] SendFormParts[]), admin4: for an edition
   composed of blocks, the note that the published state of its layout is sent, and the mail check (warnings, never a
   stop). Same data and actions as design/standard/templates/newsletter/layout/send_form_part.tpl.
   Variables: node_id, object_version *}
{def $info = fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )}
{if $info.is_layout}
{def $i18n = 'cjw_newsletter/layout'
     $check = fetch( 'newsletter', 'layout_check', hash( 'node_id', $node_id ) )
     $open = concat( 'newsletter/layout/open/', $info.object_id )}
<section class="a4-card cjwnl-layout-part" aria-labelledby="cjwnl-a4-layout-part">
<div class="a4-card-body">
    <h2 class="a4-h2" id="cjwnl-a4-layout-part">{'Layout edition'|i18n( $i18n )}</h2>
    {if $check.published|not}
        <p class="a4-notice is-bad" role="alert">{'The layout of this edition was never published. Publish it in the layout editor first.'|i18n( $i18n )} <a href={$open|ezurl}>{'Edit layout'|i18n( $i18n )}</a></p>
    {elseif $check.newer_draft}
        <p class="a4-notice is-warn" role="status">{'The layout has changes that are not published: the published state is sent.'|i18n( $i18n )} <a href={$open|ezurl}>{'Edit layout'|i18n( $i18n )}</a></p>
    {/if}
    {if $check.warnings|count}
        <p class="a4-help">{'The mail check has warnings. They do not stop the send.'|i18n( $i18n )} <a href={concat( 'newsletter/layout/check/', $info.object_id )|ezurl}>{'Mail check'|i18n( $i18n )}</a></p>
        {include uri='design:newsletter/layout/warnings.tpl' warnings=$check.warnings open_url=$open}
    {elseif $check.published}
        <p class="a4-help"><span class="a4-badge is-ok">{'OK'|i18n( $i18n )}</span> {'The mail check found nothing.'|i18n( $i18n )}</p>
    {/if}
</div>
</section>
{undef $i18n $check $open}
{/if}
{undef $info}
