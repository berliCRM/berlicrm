<div class="container-fluid py-3">
    <a class="btn btn-light mb-3" href="index.php?module=Documents&amp;view=List">{vtranslate('LBL_BACK', 'Vtiger')}</a>
    <h3>{vtranslate('LBL_FILE_DUPLICATES', 'Documents')}</h3>
    {if !$DUPLICATE_GROUPS}
        <p>{vtranslate('LBL_NO_FILE_DUPLICATES', 'Documents')}</p>
    {/if}
    {foreach key=HASH item=DOCUMENTS from=$DUPLICATE_GROUPS}
        <section class="card mb-3">
            <div class="card-header text-break">
                SHA-256 <code>{$HASH|escape:'html'}</code>
            </div>
            <ul class="list-group list-group-flush">
                {foreach item=DOCUMENT from=$DOCUMENTS}
                    <li class="list-group-item">
                        <a href="index.php?module=Documents&amp;view=Detail&amp;record={$DOCUMENT.notesid|intval}">
                            {if $DOCUMENT.title}
                                {$DOCUMENT.title|escape:'html'}
                            {else}
                                {vtranslate('SINGLE_Documents', 'Documents')} #{$DOCUMENT.notesid|intval}
                            {/if}
                        </a>
                        {if $DOCUMENT.filename}
                            <span class="text-muted ms-2">{$DOCUMENT.filename|escape:'html'}</span>
                        {/if}
                    </li>
                {/foreach}
            </ul>
        </section>
    {/foreach}
    <div class="d-flex gap-2">
        {if $PREVIOUS_PAGE}
            <a class="btn btn-light" rel="prev" href="index.php?module=Documents&amp;view=FileDuplicates&amp;page={$PREVIOUS_PAGE}">&larr; {vtranslate('LBL_DUPLICATES_PREVIOUS_PAGE', 'Documents')}</a>
        {/if}
        {if $NEXT_PAGE}
            <a class="btn btn-light" rel="next" href="index.php?module=Documents&amp;view=FileDuplicates&amp;page={$NEXT_PAGE}">{vtranslate('LBL_DUPLICATES_NEXT_PAGE', 'Documents')} &rarr;</a>
        {/if}
    </div>
</div>
