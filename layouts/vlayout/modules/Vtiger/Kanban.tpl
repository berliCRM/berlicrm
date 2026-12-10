{* The board uses text nodes for all record values; configuration is HTML-attribute escaped by the view. *}
<section id="{$KANBAN_MODULE|escape:'html'}Kanban" class="kb" data-config="{$KANBAN_CONFIG nofilter}">
    <div class="kb-initial" role="status">{vtranslate('LBL_KANBAN_LOADING', $KANBAN_MODULE)|escape:'html'}</div>
    <noscript>{vtranslate('LBL_KANBAN_JAVASCRIPT', $KANBAN_MODULE)|escape:'html'}</noscript>
</section>
