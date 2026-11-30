{* Text of the layout block "button": the label, then the absolute address. *}
{if and( $block.values.text|ne( '' ), first_set( $block.values.link, '' )|ne( '' ) )}{$block.values.text}: {cond( $block.values.link|begins_with( '[[' ), $block.values.link, $block.values.link|cjwnl_abs_url )}{"\n"}{"\n"}{/if}
