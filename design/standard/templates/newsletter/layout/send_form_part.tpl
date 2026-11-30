{* The part of layout editions in the send form ([ExtensionPointSettings] SendFormParts[]): for an edition composed of
   blocks, the note that the published state of its layout is sent, and the mail check (warnings, never a stop).
   CjwNewsletterLayoutHooks::sendFormValidate() refuses a skin without layout frame and a layout never published.
   Variables: node_id, object_version *}
{def $info = fetch( 'newsletter', 'layout_edition', hash( 'node_id', $node_id ) )}
{if $info.is_layout}
{def $i18n = 'cjw_newsletter/layout'
     $check = fetch( 'newsletter', 'layout_check', hash( 'node_id', $node_id ) )
     $open = concat( 'newsletter/layout/open/', $info.object_id )}
<div class="block cjwnl-layout-part">
    <label>{'Layout edition'|i18n( $i18n )}:</label>
    {if $check.published|not}
        <div class="message-error" role="alert"><p>{'The layout of this edition was never published. Publish it in the layout editor first.'|i18n( $i18n )} <a href={$open|ezurl}>{'Edit layout'|i18n( $i18n )}</a></p></div>
    {elseif $check.newer_draft}
        <div class="message-warning" role="status"><p>{'The layout has changes that are not published: the published state is sent.'|i18n( $i18n )} <a href={$open|ezurl}>{'Edit layout'|i18n( $i18n )}</a></p></div>
    {/if}
    {if $check.warnings|count}
        <p class="cjwnl-hint">{'The mail check has warnings. They do not stop the send.'|i18n( $i18n )} <a href={concat( 'newsletter/layout/check/', $info.object_id )|ezurl}>{'Mail check'|i18n( $i18n )}</a></p>
        {include uri='design:newsletter/layout/warnings.tpl' warnings=$check.warnings open_url=$open}
    {elseif $check.published}
        <p class="cjwnl-hint">{'The mail check found nothing.'|i18n( $i18n )}</p>
    {/if}
</div>
{undef $i18n $check $open}
{/if}
{undef $info}
