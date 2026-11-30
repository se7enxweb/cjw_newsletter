{* The queue delivery block of the newsletter dashboard in admin4 ([ExtensionPointSettings] DashboardBlocks[]): whether
   the sends go through the job queue, why not when it is switched on but not in effect, the newsletter's jobs per
   state and the items of unknown outcome.
   Same data as design/standard/templates/newsletter/dashboard/queue_delivery.tpl
   Data: summary.areas.CjwNewsletterQueueDeliveryHooks (CjwNewsletterQueueDeliveryHooks::dashboardSummary()). *}
{if is_set( $summary.areas.CjwNewsletterQueueDeliveryHooks )}
{def $q = $summary.areas.CjwNewsletterQueueDeliveryHooks
     $i18n = 'cjw_newsletter/queue'}
<section class="a4-card a4-stack" id="nl-dashboard-queue-delivery">
    <h2 class="a4-h2">{'Queue delivery'|i18n( $i18n )}
    {if $q.in_effect}<span class="a4-badge is-ok">{'Sends go through the job queue'|i18n( $i18n )}</span>
    {elseif $q.switched_on}<span class="a4-badge is-warn">{'Switched on, but not available'|i18n( $i18n )}</span>
    {else}<span class="a4-badge">{'Delivered by the cron'|i18n( $i18n )}</span>{/if}</h2>
    {if and( $q.switched_on, $q.in_effect|not )}
    <p class="a4-notice is-warn">{if $q.reason|eq( 'not_active' )}{'The extension expqueue is not active in this siteaccess: the cronjob parts send the newsletters.'|i18n( $i18n )}
    {else}{'The tables of the job queue are missing: the cronjob parts send the newsletters.'|i18n( $i18n )}{/if}</p>
    {/if}
    {if $q.in_effect}
    <ul class="a4-figures">
        {foreach $q.jobs as $job_state => $count}
        <li class="a4-figure{if $job_state|eq( 'dead' )} is-bad{/if}"><strong>{$count}</strong><span>{$job_state|wash}</span></li>
        {/foreach}
        <li class="a4-figure{if $q.unknown|gt( 0 )} is-warn{/if}"><strong>{$q.unknown}</strong><span>{'unknown outcome'|i18n( $i18n )}</span></li>
    </ul>
    {elseif $q.unknown|gt( 0 )}
    <ul class="a4-figures">
        <li class="a4-figure is-warn"><strong>{$q.unknown}</strong><span>{'unknown outcome'|i18n( $i18n )}</span></li>
    </ul>
    {/if}
</section>
{undef $q $i18n}
{/if}
