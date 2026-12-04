{*  newsletter/layout/check.tpl (cjw_newsletter 5.2.0, layout editions)

    The mail check of a layout edition: what will not work in every mail program. Warnings only; none stops a send.
    Variables: edition, check (CjwNewsletterLayoutHooks::fetchCheck()), editor_url, notices.
*}
{ezcss_require( array( 'newsletter_ui.css' ) )}
{def $i18n = 'cjw_newsletter/layout'
     $open = concat( 'newsletter/layout/open/', $edition.id )}
<div class="newsletter newsletter-layout-check">
<div class="context-block nl">
    <div class="box-header">
        <h1 class="context-title">{'Mail check of "%name"'|i18n( $i18n,, hash( '%name', $edition.name ) )|wash}</h1>
        <div class="header-mainline"></div>
    </div>
    <div class="box-content">
        {include uri='design:parts/newsletter/notices.tpl' notices=$notices}
        <p>
            <a class="button" href={concat( 'content/view/full/', $edition.main_node_id )|ezurl}>{'The edition'|i18n( $i18n )}</a>
            {if $editor_url|ne( '' )}<a class="button" href={$editor_url|ezurl}>{'Edit layout'|i18n( $i18n )}</a>{/if}
        </p>
        {if $check.published|not}
        <div class="message-warning" role="status"><h2>{'The layout was never published: a send is refused until it is.'|i18n( $i18n )}</h2></div>
        {elseif $check.newer_draft}
        <div class="message-warning" role="status"><h2>{'The layout has changes that are not published: the published state is checked and sent.'|i18n( $i18n )}</h2></div>
        {/if}
        <p>{'The check reads the mail as it is rendered (in the list\'s skin and main language); it does not open it in mail programs. Warnings do not stop a send.'|i18n( $i18n )}</p>
        <p>{'Size of the HTML part: %size of %limit bytes.'|i18n( $i18n,, hash( '%size', $check.size, '%limit', $check.limit ) )}</p>
        {if $check.warnings|count}
            {include uri='design:newsletter/layout/warnings.tpl' warnings=$check.warnings open_url=$open}
        {else}
            <p><span class="nl-pill is-ok">{'OK'|i18n( $i18n )}</span> {'The mail check found nothing.'|i18n( $i18n )}</p>
        {/if}
    </div>
</div>
</div>
{undef $i18n $open}
