{* Text of the layout block "quote": the quote in quotation marks, then author and source. *}
{if $block.values.quote|ne( '' )}"{$block.values.quote|cjwnl_text_wrap( 70 )}"{"\n"}{if or( $block.values.author|ne( '' ), $block.values.source|ne( '' ) )}-- {$block.values.author}{if and( $block.values.author|ne( '' ), $block.values.source|ne( '' ) )}, {/if}{$block.values.source}{"\n"}{/if}{"\n"}{/if}
