{* Text of the layout block "list": its items, each with its absolute address. *}
{def $items = first_set( $block.values.items, array() )}{if $items|count}{if $block.name|ne( '' )}{$block.name|cjwnl_text_underline( '-' )}{"\n"}{/if}{foreach $items as $node}- {$node.name}: {$node.url_alias|cjwnl_abs_url}{"\n"}{/foreach}{"\n"}{/if}{undef $items}
