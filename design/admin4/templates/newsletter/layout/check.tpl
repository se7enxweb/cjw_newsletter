{* The mail check of a layout edition, admin4: what will not work in every mail program. Warnings only; none stops a
   send. Same data and actions as design/standard/templates/newsletter/layout/check.tpl.
   Variables: edition, check (CjwNewsletterLayoutHooks::fetchCheck()), editor_url, notices. *}
{def $i18n = 'cjw_newsletter/layout'
     $open = concat( 'newsletter/layout/open/', $edition.id )}
<div class="a4-page newsletter newsletter-layout-check">
    <div class="a4-pagehead">
        <div class="a4-pagehead-main">
            <h1 class="a4-pagehead-title">{'Mail check of "%name"'|i18n( $i18n,, hash( '%name', $edition.name ) )|wash}</h1>
            <p class="a4-pagehead-sub">{'The check reads the mail as it is rendered (in the list\'s skin and main language); it does not open it in mail programs. Warnings do not stop a send.'|i18n( $i18n )}</p>
        </div>
        <div class="a4-pagehead-actions">
            <a class="a4-btn" href={concat( 'content/view/full/', $edition.main_node_id )|ezurl}>{'The edition'|i18n( $i18n )}</a>
            {if $editor_url|ne( '' )}<a class="a4-btn a4-btn-primary" href={$editor_url|ezurl}>{'Edit layout'|i18n( $i18n )}</a>{/if}
        </div>
    </div>

    {include uri='design:parts/newsletter/notices.tpl' notices=$notices}

    {if $check.published|not}
    <p class="a4-notice is-warn" role="status">{'The layout was never published: a send is refused until it is.'|i18n( $i18n )}</p>
    {elseif $check.newer_draft}
    <p class="a4-notice is-warn" role="status">{'The layout has changes that are not published: the published state is checked and sent.'|i18n( $i18n )}</p>
    {/if}

    <section class="a4-card">
        <div class="a4-card-body">
            <dl class="a4-facts">
                <div><dt>{'Size of the HTML part'|i18n( $i18n )}</dt><dd>{'%size of %limit bytes'|i18n( $i18n,, hash( '%size', $check.size, '%limit', $check.limit ) )}</dd></div>
                <div><dt>{'Warnings'|i18n( $i18n )}</dt><dd>{$check.warnings|count}</dd></div>
            </dl>
            {if $check.warnings|count}
                {include uri='design:newsletter/layout/warnings.tpl' warnings=$check.warnings open_url=$open}
            {else}
                <p class="a4-help"><span class="a4-badge is-ok">{'OK'|i18n( $i18n )}</span> {'The mail check found nothing.'|i18n( $i18n )}</p>
            {/if}
        </div>
    </section>
</div>
{undef $i18n $open}
