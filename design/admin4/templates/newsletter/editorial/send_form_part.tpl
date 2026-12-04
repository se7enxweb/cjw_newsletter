{* The editorial part of the send form ([ExtensionPointSettings] SendFormParts[]), admin4: the approval state of the version and the
   articles taken from the pool, with links to the approval and to the picker. It is inside the send form, so it has links only,
   no form of its own. Same data and actions as design/standard/templates/newsletter/editorial/send_form_part.tpl.
   Variables: node_id, object_version. *}
{if and( $object_version, is_set( $object_version.contentobject_id ) )}
{def $ap = fetch( 'newsletter', 'approval_state', hash( 'edition_contentobject_id', $object_version.contentobject_id, 'version', $object_version.version ) )
     $picks = fetch( 'newsletter', 'edition_articles', hash( 'edition_contentobject_id', $object_version.contentobject_id ) )}
<section class="a4-card" aria-labelledby="cjwnl-a4-send-editorial">
    <div class="a4-card-body">
    <h2 class="a4-h2" id="cjwnl-a4-send-editorial">{'Editorial'|i18n( 'cjw_newsletter/editorial' )}</h2>
    {if and( $ap, $ap.required )}
    <p>{'Approval'|i18n( 'cjw_newsletter/editorial' )}: {include uri='design:newsletter/editorial/approval_pill.tpl' state=$ap.state}
        <a href={concat( 'newsletter/approval/', $object_version.contentobject_id, '/', $object_version.version )|ezurl}>{if or( $ap.may_send, eq( $ap.mode, 2 ) )}{'Details'|i18n( 'cjw_newsletter/editorial' )}{else}{'Ask for or give the approval'|i18n( 'cjw_newsletter/editorial' )}{/if}</a></p>
    {if $ap.may_send|not}<p class="nl-danger a4-bad-text">{if and( eq( $ap.mode, 2 ), $ap.message )}{$ap.message|wash}{else}{'The list needs an approval: this version cannot be sent before it is approved.'|i18n( 'cjw_newsletter/editorial' )}{/if}</p>{/if}
    {/if}
    <p>{'Articles from the pool'|i18n( 'cjw_newsletter/editorial' )}: <strong>{$picks|count}</strong>
        {if $node_id}<a href={concat( 'newsletter/article_pool/', $node_id )|ezurl}>{'Pick articles'|i18n( 'cjw_newsletter/editorial' )}</a>{/if}</p>
    </div>
</section>
{undef $ap $picks}
{/if}
