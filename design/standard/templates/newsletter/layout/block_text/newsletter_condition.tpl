{* Text of the block "newsletter_condition": the text of its blocks between the markers of its condition. *}
{if $children.text|ne( '' )}{cjwnl_condition_open( $block.values.settings )}{$children.text}{cjwnl_condition_close()}{/if}
