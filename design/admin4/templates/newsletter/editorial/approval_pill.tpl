{* The state of an approval as a badge, admin4. Same data and actions as design/standard/templates/newsletter/editorial/approval_pill.tpl. Parameter: state (none, pending, approved, rejected, withdrawn, approved_workflow, workflow_running, workflow_closed,
   workflow_cancelled, workflow_none, workflow_unavailable, workflow_error). *}
{switch match=$state}
{case match='approved'}<span class="a4-badge is-ok">{'approved'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case match='approved_workflow'}<span class="a4-badge is-ok">{'approved by workflow'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case match='workflow_running'}<span class="a4-badge is-warn">{'waiting for the workflow'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case in=array( 'workflow_closed', 'workflow_cancelled', 'workflow_none', 'workflow_unavailable', 'workflow_error' )}<span class="a4-badge is-bad">{'not approved by a workflow'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case match='pending'}<span class="a4-badge is-warn">{'waiting for approval'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case match='rejected'}<span class="a4-badge is-bad">{'rejected'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case match='withdrawn'}<span class="a4-badge">{'replaced'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{case}<span class="a4-badge">{'not asked for yet'|i18n( 'cjw_newsletter/editorial' )}</span>{/case}
{/switch}
