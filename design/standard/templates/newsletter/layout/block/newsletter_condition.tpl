{* Mail rendering of the block "newsletter_condition": its blocks between the markers of its condition; a subscriber
   who does not match it gets nothing in their place (the markers are resolved when the mail is sent). *}
{if $children.html|ne( '' )}{cjwnl_condition_open( $block.values.settings )}{$children.html}{cjwnl_condition_close()}{/if}
