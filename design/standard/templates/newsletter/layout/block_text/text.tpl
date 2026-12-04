{* Text of the layout block "text": the text as it was written. *}
{if $block.values.content|ne( '' )}{$block.values.content|cjwnl_text_wrap( 72 )}{"\n"}{"\n"}{/if}
