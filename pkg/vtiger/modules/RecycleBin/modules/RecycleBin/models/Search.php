<?php
/**
 * Shared validation and SQL construction for permission-filtered recycle-bin operations.
 *
 * @package RecycleBin
 */
class RecycleBin_Search_Model {
    /**
     * Abort an unauthorized recycle-bin operation with the native permission error.
     *
     * @return never
     * @throws AppException Always.
     */
    public static function denied() { throw new AppException(vtranslate('LBL_PERMISSION_DENIED')); }
    /**
     * Require access to RecycleBin and, when specified, a supported readable source module.
     *
     * @param string $sourceModule Source module name, or an empty string for RecycleBin itself.
     * @return Vtiger_Module_Model The authorized module model.
     * @throws AppException If the current user or selection is not permitted.
     */
    public static function assertAccess($sourceModule='') {
        $privileges=Users_Privileges_Model::getCurrentUserPrivilegesModel();
        $bin=Vtiger_Module_Model::getInstance('RecycleBin');
        if (!$bin || !$bin->isActive() || !$privileges->hasModulePermission($bin->getId())) { self::denied(); }
        if ($sourceModule==='') { return $bin; }
        if (!is_string($sourceModule) || !preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/D',$sourceModule)) { self::denied(); }
        foreach ((new RecycleBin_Module_Model())->getAllModuleList() as $module) {
            if ($module->getName()===$sourceModule) { return $module; }
        }
        self::denied();
    }
    /**
     * Require both access to RecycleBin and an administrator account.
     *
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     */
    public static function assertAdmin() {
        self::assertAccess();
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { self::denied(); }
    }
    /**
     * Check whether a field may be read in detail view and is not a password field.
     *
     * @param Vtiger_Module_Model $module Source module.
     * @param string $name Technical field name.
     * @return bool Whether the field can participate in search or metadata filters.
     */
    public static function readable($module,$name) {
        $field=$module->getField($name);
        return $field && $field->isViewableInDetailView() && !in_array($field->getFieldDataType(),array('password'),true);
    }
    /**
     * Validate search text, ISO date boundaries and the deleted-by user ID.
     *
     * Empty boundaries remain unrestricted; the inclusive end date is converted
     * to an exclusive next-day boundary only when building SQL.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return array{rb_query:string,rb_from:string,rb_to:string,rb_actor:string} Normalized filters.
     * @throws AppException If a filter or selection has an invalid value.
     */
    public static function filters(Vtiger_Request $request) {
        $out=array();
        foreach (array('rb_query','rb_from','rb_to','rb_actor') as $key) {
            $value=$request->get($key,'');
            if (!is_string($value) && !is_int($value)) { throw new AppException(vtranslate('LBL_RB_INVALID_FILTERS','RecycleBin')); }
            $out[$key]=trim((string)$value);
        }
        if (mb_strlen($out['rb_query'],'UTF-8')>160) { throw new AppException(vtranslate('LBL_RB_INVALID_FILTERS','RecycleBin')); }
        foreach (array('rb_from','rb_to') as $key) {
            if ($out[$key]==='') { continue; }
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$out[$key]);
            if (!$date || $date->format('Y-m-d')!==$out[$key]) { throw new AppException(vtranslate('LBL_RB_INVALID_FILTERS','RecycleBin')); }
        }
        if ($out['rb_from']!=='' && $out['rb_to']!=='' && $out['rb_from']>$out['rb_to']) { throw new AppException(vtranslate('LBL_RB_INVALID_FILTERS','RecycleBin')); }
        if ($out['rb_actor']!=='' && !preg_match('/\A[1-9][0-9]{0,9}\z/D',$out['rb_actor'])) { throw new AppException(vtranslate('LBL_RB_INVALID_FILTERS','RecycleBin')); }
        return $out;
    }
    /**
     * List readable names, record-number fields, email addresses and phone fields.
     *
     * Reference fields and password fields are excluded; long text is not searched.
     *
     * @param Vtiger_Module_Model $module Source module.
     * @return string[] Technical field names allowed for literal substring search.
     */
    public static function searchFields($module) {
        $out=array(); $names=$module->getNameFields();
        foreach ($module->getFields() as $name=>$field) {
            if (self::readable($module,$name) && !$field->isReferenceField()
                    && (in_array($name,$names,true) || in_array($field->getFieldDataType(),array('email','phone'),true) || (int)$field->get('uitype')===4)) { $out[]=$name; }
        }
        return $out;
    }
    /**
     * Build a parameterized deleted-record query while retaining native access-control joins.
     *
     * Only the root deletion predicate changes. Native joins and combined-view
     * aliases are preserved, wildcards in user text are escaped, and date bounds
     * are converted from the user time zone to the database time zone. The supplied
     * generator is reset and prepared; callers use a request-local clone.
     *
     * @param QueryGenerator $generator Native generator configured for the source module.
     * @param Vtiger_Module_Model $module Authorized source module.
     * @param array{rb_query:string,rb_from:string,rb_to:string,rb_actor:string} $filters Validated filters.
     * @param bool $idsOnly Return distinct CRM IDs instead of the native list projection.
     * @return array{0:string,1:array<int,int|string>} SQL and its ordered bound parameters.
     * @throws AppException If a requested metadata filter targets a hidden field.
     * @throws RuntimeException If the native query cannot be transformed safely.
     */
    public static function query($generator,$module,$filters,$idsOnly=false) {
        $fields=$filters['rb_query']!=='' ? self::searchFields($module) : array();
        foreach ($fields as $field) { $generator->addWhereField($field); }
        $generator->reset();
        $native=$generator->getQuery(); // Retain every native join, including combined-view aliases.
        $nativeWhere=$generator->getWhereClause();
        if ($nativeWhere==='' || substr($native,-strlen($nativeWhere))!==$nativeWhere) { throw new RuntimeException('Cannot safely locate the deleted-record predicate.'); }
        $prefix=substr($native,0,-strlen($nativeWhere));
        if ($idsOnly) {
            $select='SELECT '.$generator->getSelectClauseColumnSQL();
            if (strncmp($prefix,$select,strlen($select))!==0) { throw new RuntimeException('Cannot safely build the recycle-bin selection.'); }
            $prefix='SELECT DISTINCT vtiger_crmentity.crmid'.substr($prefix,strlen($select));
        }
        $where=$nativeWhere;
        $where=preg_replace('/\A\s*WHERE\s+vtiger_crmentity\.deleted\s*=\s*0\b/i',' WHERE vtiger_crmentity.deleted = 1',$where,1,$replaced);
        if ($replaced!==1) { throw new RuntimeException('Cannot safely build the deleted-record query.'); }
        $params=array($module->getName()); $where.=' AND vtiger_crmentity.setype = ?';
        if ($filters['rb_query']!=='') {
            $conditions=array();
            $like='%'.str_replace(array('!','%','_'),array('!!','!%','!_'),$filters['rb_query']).'%';
            $nameColumns=array();
            foreach ($fields as $name) {
                $column=$generator->getSQLColumn($name);
                if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*\z/D',$column)) { continue; }
                $conditions[]=$column." LIKE ? ESCAPE '!'"; $params[]=$like;
                if (in_array($name,$module->getNameFields(),true)) { $nameColumns[]=$column; }
            }
            if (count($nameColumns)>1 && count($nameColumns)===count($module->getNameFields())) {
                $conditions[]="CONCAT_WS(' ',".implode(',',$nameColumns).") LIKE ? ESCAPE '!'"; $params[]=$like;
            }
            if (preg_match('/\A[1-9][0-9]{0,18}\z/D',$filters['rb_query'])) { $conditions[]='vtiger_crmentity.crmid = ?'; $params[]=$filters['rb_query']; }
            $where.=' AND ('.($conditions ? implode(' OR ',$conditions) : '1=0').')';
        }
        if ($filters['rb_from']!=='' || $filters['rb_to']!=='') {
            if (!self::readable($module,'modifiedtime')) { self::denied(); }
            $userZone=new DateTimeZone(Users_Record_Model::getCurrentUserModel()->get('time_zone') ?: 'UTC');
            $dbZone=new DateTimeZone(DateTimeField::getDBTimeZone());
            foreach (array('rb_from','rb_to') as $key) {
                if ($filters[$key]==='') { continue; }
                $date=new DateTimeImmutable($filters[$key].' 00:00:00',$userZone);
                if ($key==='rb_to') { $date=$date->modify('+1 day'); }
                $where.=' AND vtiger_crmentity.modifiedtime '.($key==='rb_from'?'>=':'<').' ?';
                $params[]=$date->setTimezone($dbZone)->format('Y-m-d H:i:s');
            }
        }
        if ($filters['rb_actor']!=='') {
            if (!self::readable($module,'modifiedby')) { self::denied(); }
            $where.=' AND vtiger_crmentity.modifiedby = ?'; $params[]=(int)$filters['rb_actor'];
        }
        return array($prefix.$where,$params);
    }
    /**
     * Normalize explicit selections or exclusions into unique positive integer IDs.
     *
     * Accepts arrays, JSON arrays or comma-separated IDs. The special all-records
     * selection is handled by the list model, not by this parser.
     *
     * @param mixed $value Untrusted selection value from the request.
     * @return int[] Unique IDs, with a maximum of 10,000 submitted items.
     * @throws AppException If a filter or selection has an invalid value.
     */
    public static function ids($value) {
        if (is_string($value)) {
            $value=trim($value);
            if (substr($value,0,1)==='[') { $value=json_decode($value,true); }
            elseif ($value==='') { $value=array(); }
            else { $value=explode(',',$value); }
        }
        if (!is_array($value) || count($value)>10000) { self::denied(); }
        $ids=array();
        foreach ($value as $id) {
            if ((!is_string($id) && !is_int($id)) || !preg_match('/\A[1-9][0-9]{0,9}\z/D',(string)$id)) { self::denied(); }
            $ids[(int)$id]=(int)$id;
        }
        return array_values($ids);
    }
}
