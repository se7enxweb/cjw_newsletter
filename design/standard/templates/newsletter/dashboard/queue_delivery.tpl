{* The queue delivery block of the newsletter dashboard ([ExtensionPointSettings] DashboardBlocks[]): whether the sends
   go through the job queue, why not when it is switched on but not in effect, the newsletter's jobs per state and
   the items of unknown outcome.
   Data: summary.areas.CjwNewsletterQueueDeliveryHooks (CjwNewsletterQueueDeliveryHooks::dashboardSummary()). *}
{if is_set( $summary.areas.CjwNewsletterQueueDeliveryHooks )}
{def $q = $summary.areas.CjwNewsletterQueueDeliveryHooks
     $i18n = 'cjw_newsletter/queue'}
<section class="nl-card nl-area-queue" id="nl-dashboard-queue-delivery">
    <h2>{'Queue delivery'|i18n( $i18n )}
    {if $q.in_effect}<span class="nl-pill is-ok">{'Sends go through the job queue'|i18n( $i18n )}</span>
    {elseif $q.switched_on}<span class="nl-pill is-warn">{'Switched on, but not available'|i18n( $i18n )}</span>
    {else}<span class="nl-pill is-muted">{'Delivered by the cron'|i18n( $i18n )}</span>{/if}</h2>
    {if and( $q.switched_on, $q.in_effect|not )}
    <p class="nl-hint">{if $q.reason|eq( 'not_active' )}{'The extension expqueue is not active in this siteaccess: the cronjob parts send the newsletters.'|i18n( $i18n )}
    {else}{'The tables of the job queue are missing: the cronjob parts send the newsletters.'|i18n( $i18n )}{/if}</p>
    {/if}
    <ul class="nl-stats">
        {if $q.in_effect}
        {foreach $q.jobs as $job_state => $count}
        <li><strong{if $job_state|eq( 'dead' )} class="nl-danger"{/if}>{$count}</strong><span class="nl-muted">{$job_state|wash}</span></li>
        {/foreach}
        {/if}
        <li><strong{if $q.unknown|gt( 0 )} class="nl-danger"{/if}>{$q.unknown}</strong><span class="nl-muted">{'unknown outcome'|i18n( $i18n )}</span></li>
    </ul>
</section>
{undef $q $i18n}
{/if}
