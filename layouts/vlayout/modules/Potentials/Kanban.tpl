{* The board uses text nodes for all record values; configuration is HTML-attribute escaped by the view. *}
<section id="potentialsKanban" class="kb" data-config="{$KANBAN_CONFIG nofilter}">
    <div class="kb-initial" role="status">{vtranslate('LBL_KANBAN_LOADING', 'Potentials')|escape:'html'}</div>
    <noscript>{vtranslate('LBL_KANBAN_JAVASCRIPT', 'Potentials')|escape:'html'}</noscript>
</section>
