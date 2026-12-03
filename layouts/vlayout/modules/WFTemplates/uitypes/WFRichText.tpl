{assign var=FIELD_NAME value=$FIELD_MODEL->get('name')}
<textarea class="span11 wf-richtext" id="{$MODULE}_editView_fieldName_{$FIELD_NAME}" name="{$FIELD_MODEL->getFieldName()}" data-validation-engine="validate[{if $FIELD_MODEL->isMandatory()}required,{/if}funcCall[Vtiger_Base_Validator_Js.invokeValidation]]" data-fieldinfo='{$FIELD_MODEL->getFieldInfo()|@json_encode:JSON_HEX_APOS}'>{$FIELD_MODEL->getEditViewDisplayValue($FIELD_MODEL->get('fieldvalue'))}</textarea>
{if $MODULE eq 'WFTemplates'}
<p>Platzhalter: &#123;&#123;object.wf_name&#125;&#125;, &#123;&#123;object.wf_area&#125;&#125;, &#123;&#123;object.wf_body&#125;&#125;, &#123;&#123;expose.wf_body&#125;&#125;. Weitere sichtbare Objekt- und Exposéfelder mit technischem Feldnamen verwendbar.</p>
{/if}