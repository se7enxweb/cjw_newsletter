{* Text of the layout block "rich_text": its filtered HTML as text (mail_text). *}
{if $mail_text|ne( '' )}{$mail_text|cjwnl_text_wrap( 72 )}{"\n"}{"\n"}{/if}
