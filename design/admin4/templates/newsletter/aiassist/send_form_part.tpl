{* The AI assist part of the send form ([ExtensionPointSettings] SendFormParts[]), admin4: the copy check of the edition
   (rules, no AI) and, where the AI service may be used, subject proposals for the A/B test and an AI review of the text.
   The AI controls are hidden until design/standard/javascript/cjwnl_ai_assist.js shows them; it asks newsletter/ai_assist.
   Nothing is posted with the send form. Same data and actions as design/standard/templates/newsletter/aiassist/send_form_part.tpl.
   node_id, object_version *}
{def $i18n = 'cjw_newsletter/aiassist'
     $check = fetch( 'newsletter', 'copy_check', hash( 'node_id', $node_id ) )
     $ai = fetch( 'newsletter', 'ai_available', hash() )
     $languages = cond( $ai, fetch( 'newsletter', 'ai_languages', hash( 'node_id', $node_id ) ), array() )}
{if or( $check.enabled, $ai )}
<section class="a4-card cjwnl-ai-part" aria-labelledby="cjwnl-a4-copy-check">
<div class="a4-card-body">
    <h2 class="a4-h2" id="cjwnl-a4-copy-check">{'Copy check'|i18n( $i18n )}</h2>
    {if $check.enabled}
        {if $check.findings|count|eq( 0 )}
        <p class="a4-help"><span class="a4-badge is-ok">{'OK'|i18n( $i18n )}</span> {'The copy check found nothing.'|i18n( $i18n )}</p>
        {else}
        <p class="a4-help">{'Findings are warnings and do not stop the send, unless the administrator made a check blocking. A test send is never stopped.'|i18n( $i18n )}</p>
        <div class="a4-table-wrap"><table class="a4-table cjwnl-copy-check">
            <thead><tr><th scope="col">{'Finding'|i18n( $i18n )}</th><th scope="col">{'Output format'|i18n( $i18n )}</th><th scope="col">{'Where'|i18n( $i18n )}</th></tr></thead>
            <tbody>
            {foreach $check.findings as $finding}
            <tr class="cjwnl-copy-check-{$finding.id|wash}">
                <td><span class="a4-badge {cond( $finding.blocking, 'is-bad', eq( $finding.level, 'info' ), 'is-info', 'is-warn' )}">{cond( $finding.blocking, 'blocks the send'|i18n( $i18n ), eq( $finding.level, 'info' ), 'note'|i18n( $i18n ), 'warning'|i18n( $i18n ) )}</span> {$finding.text|wash}</td>
                <td>{if $finding.format_name}{$finding.format_name|wash}{else}<span class="a4-meta">{'the edition'|i18n( $i18n )}</span>{/if}</td>
                <td class="a4-wrap">{$finding.place|shorten( 120 )|wash}</td>
            </tr>
            {/foreach}
            </tbody>
        </table></div>
        {/if}
    {/if}

    {if $ai}
    {ezscript_require( array( 'cjwnl_ai_assist.js' ) )}
    <div class="cjwnl-ai-assist"
         data-url={'newsletter/ai_assist'|ezurl( 'double', 'full' )}
         data-node-id="{$node_id|int}"
         data-label-check="{'AI — check'|i18n( $i18n )|wash}"
         data-label-use="{'Use'|i18n( $i18n )|wash}"
         data-label-busy="{'Asking the AI service …'|i18n( $i18n )|wash}"
         data-label-failed="{'The request to the AI service failed.'|i18n( $i18n )|wash}"
         data-kind-spelling="{'spelling'|i18n( $i18n )|wash}"
         data-kind-grammar="{'grammar'|i18n( $i18n )|wash}"
         data-kind-tone="{'tone'|i18n( $i18n )|wash}"
         data-kind-spam="{'spam filter'|i18n( $i18n )|wash}"
         data-kind-unclear="{'unclear'|i18n( $i18n )|wash}"
         data-class-check="a4-badge is-warn"
         data-class-kind="a4-badge is-info"
         data-class-button="a4-btn a4-btn-small">
        <div data-cjwnl-ai-control="1" hidden><div class="a4-field">
            <h3 class="a4-h3">{'Subject proposals'|i18n( $i18n )}</h3>
            <p class="a4-help">{"The AI service proposes subjects for the A/B test from the edition's content. Use puts a proposal into the first empty subject variant; nothing you typed is replaced. Check every proposal before you send."|i18n( $i18n )}</p>
            <div class="a4-actions"><button type="button" class="a4-btn cjwnl-ai-propose">{'Propose subjects'|i18n( $i18n )}</button></div>
            <p class="a4-meta cjwnl-ai-proposals-status" role="status" aria-live="polite"></p>
            <ul class="a4-stack cjwnl-ai-proposals"></ul>
            <div class="cjwnl-ai-use-hint" hidden><p class="a4-help">{'Every subject variant holds text: empty one to use a proposal.'|i18n( $i18n )}</p></div>
        </div></div>
        <div data-cjwnl-ai-control="1" hidden><div class="a4-field">
            <h3 class="a4-h3">{'AI review'|i18n( $i18n )}</h3>
            <p class="a4-help">{'The AI service reviews the text for spelling, grammar, tone and wording that spam filters dislike. The findings are hints; nothing is changed in the edition.'|i18n( $i18n )}</p>
            <div class="a4-row">
                {if $languages|count|gt( 1 )}
                <label class="a4-inline-label" for="cjwnl-ai-language">{'Language'|i18n( $i18n )}</label>
                <select class="a4-input cjwnl-ai-language" id="cjwnl-ai-language">
                    {foreach $languages as $locale => $name}<option value="{$locale|wash}">{$name|wash}</option>{/foreach}
                </select>
                {/if}
                <button type="button" class="a4-btn cjwnl-ai-review">{'Review the text'|i18n( $i18n )}</button>
            </div>
            <p class="a4-meta cjwnl-ai-review-status" role="status" aria-live="polite"></p>
            <ul class="a4-stack cjwnl-ai-findings"></ul>
        </div></div>
        <div data-cjwnl-ai-control="1" hidden><p class="a4-meta">{"Only the edition's own content is sent to the AI service, with its placeholders unresolved; no subscriber data."|i18n( $i18n )}</p></div>
    </div>
    {/if}
</div>
</section>
{/if}
{undef $i18n $check $ai $languages}
