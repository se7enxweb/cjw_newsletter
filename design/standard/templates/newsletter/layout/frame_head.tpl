{* The head lines every skin frame of a layout edition shares (included in the <head> of outputformat/layout_html.tpl):
   the colour schemes the mail declares (light only, or light and dark with the skin's DarkMode=enabled) and the media
   query that stacks the cells of column blocks (cjwnl-col) on screens narrower than the mail. A mail program without
   media queries keeps the columns side by side. Variable: skin (the skin settings). *}
{if $skin.dark_mode}
<meta name="color-scheme" content="light dark" />
<meta name="supported-color-schemes" content="light dark" />
{else}
<meta name="color-scheme" content="light" />
<meta name="supported-color-schemes" content="light" />
{/if}
<style type="text/css">
@media only screen and (max-width: {sum( $skin.content_width, 20 )}px) {literal}{
  .cjwnl-col { display: block !important; width: 100% !important; max-width: 100% !important; padding: 0 0 16px 0 !important; }
}{/literal}
</style>
