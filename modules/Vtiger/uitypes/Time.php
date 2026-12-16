<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Vtiger_Time_UIType extends Vtiger_Base_UIType {

	/**
	 * Function to get the Template name for the current UI Type object
	 * @return <String> - Template Name
	 */
	public function getTemplateName() {
		return 'uitypes/Time.tpl';
	}

	/**
	 * Function to get display value for time
	 * @param <String> time
	 * @return <String> time
	 */
	public static function getDisplayTimeValue($time) {
		$date = new DateTimeField($time);
		return $date->getDisplayTime();
	}

	/**
	 * Function to get time value in AM/PM format
	 * @param <String> $time
	 * @return <String> time
	 */
	public static function getTimeValueInAMorPM($time) {
		if($time){
			list($hours, $minutes, $seconds) = explode(':', $time);
			$format = vtranslate('PM');

			if ($hours > 12) {
				$hours = (int)$hours - 12;
			} else if ($hours < 12) {
				$format = vtranslate('AM');
			}

			//If hours zero then we need to make it as 12 AM
			if($hours == '00') {
				$hours = '12';
				$format = vtranslate('AM');
			}

			return "$hours:$minutes $format";
		} else {
			return '';
		}
	}

	/**
	 * Function to get Time value with seconds
	 * @param <String> $time
	 * @return <String> time
	 */
	public static function getTimeValueWithSeconds($time) {
		if($time){
			$timeDetails = explode(' ', $time);
			list($hours, $minutes, $seconds) = explode(':', $timeDetails[0]);
			
			// current 12h format example: 09:30 AM
			// old 12h format example: 09:30am -> will lead to 09:30am:00 -> error
			
			//assume old format
			if (is_numeric($minutes) === false && strlen($minutes) >= 2) {
				$timeDetails[] = strtoupper(substr($minutes, -2));
				$minutes = substr($minutes, 0, 2);
			} elseif (!empty($seconds) && is_numeric($seconds) === false && strlen($seconds) >= 2) {
				$timeDetails[] = strtoupper(substr($seconds, -2));
				$seconds = substr($seconds, 0, 2);
			}

			//If pm exists and if it not 12 then we need to make it to 24 hour format
			if ($timeDetails[1] === 'PM' && $hours != '12') {
				$hours = $hours+12;
			}

			if($timeDetails[1] === 'AM' && $hours == '12'){
				$hours = '00';
			}

			if(empty($seconds)) {
				$seconds = '00';
			}

			return "$hours:$minutes:$seconds";
		}else{
			return '';
		}
	}
	
	/**
	 * Function to get the Display Value, for the current field type with given DB Insert Value
	 * @param <Object> $value
	 * @return $value
	 */
	public function getDisplayValue($value, $record = false, $recordInstance = false) {
		if (trim((string) $value) === '') {
			return '';
		}
		$userModel = Users_Privileges_Model::getCurrentUserModel();
		// exclude UI 63 field with different time format  (duration_hours)
		if (strpos($value, ':') !== false) {
			$dateTimeValueObj = DateTimeField::convertToUserTimeZone($value);
			$value = $dateTimeValueObj->format('H:i');
		}
		if($userModel->get('hour_format') == '12' && strpos($value, ':') !== false){
			return self::getTimeValueInAMorPM($value);
		}
		return $value;
	}
	
	/**
	 * Function to get the display value in edit view
	 * @param $value
	 * @return converted value
	 */
	public function getEditViewDisplayValue($value) {
		if (trim((string) $value) === '') {
			return '';
		}
		$dateTimeValueObj = DateTimeField::convertToUserTimeZone($value);
		$value = $dateTimeValueObj->format('H:i');
		return self::getTimeValueInAMorPM($value);
	}
    
    public function getListSearchTemplateName() {
        return 'uitypes/TimeFieldSearchView.tpl';
    }
	
}
