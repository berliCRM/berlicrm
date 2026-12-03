<?php
/**
 * Provides the GeoCoder.inc component of the berlimap module.
 *
 * @package berlimap
 */


/* Helper class for GeoCoder, provides latitude and longitude */
/**
 * Implements the CRM geo code component using the native CRM services.
 *
 * @package berlimap
 */
class GeoCode {
    /**
     * Stores latitude for this component.
     *
     * @var mixed
     */
    public $latitude;
    /**
     * Stores longitude for this component.
     *
     * @var mixed
     */
    public $longitude;
    /**
     * Stores approx for this component.
     *
     * @var mixed
     */
    public $approx;

	/**
	 * Initializes the component and its CRM metadata.
	 *
	 * @param string $latitude Latitude used by this operation.
	 * @param string $longitude Longitude used by this operation.
	 * @param bool $approx Approx used by this operation.
	 */
	public function __construct(string $latitude, string $longitude, bool $approx = false) {
		$this->latitude = $latitude;
		$this->longitude = $longitude;
		$this->approx = $approx;
	}
}

/**
 * Implements the CRM geo coder component using the native CRM services.
 *
 * @package berlimap
 */
class GeoCoder {
    // BERLIMAP_GOOGLE_KEY
    /**
     * Stores base url for this component.
     *
     * @var mixed
     */
    private $baseUrl;
    /**
     * Stores over24hlimit for this component.
     *
     * @var mixed
     */
    private $over24hlimit = false;

    /**
     * Initializes the component and its CRM metadata.
     */
    public function __construct() {
        $this->baseUrl = 'https://maps.googleapis.com/maps/api/geocode/xml?sensor=false&output=xml';
    }

	/**
	 * Handles get over24hlimit for the berlimap module.
	 *
	 * @return bool Whether the requested condition is satisfied.
	 */
	public function getOver24hlimit(): bool {
		return $this->over24hlimit;
	}

	/**
	 * Handles set over24hlimit for the berlimap module.
	 *
	 * @param bool $value Value used by this operation.
	 * @return void No return value.
	 */
	public function setOver24hlimit(bool $value): void {
		$this->over24hlimit = $value;
	}

	/**
	 * Handles search cache for the berlimap module.
	 *
	 * @param string $id CRM record identifier.
	 * @param string $state State used by this operation.
	 * @param string $city City used by this operation.
	 * @param string $postalCode Postal code used by this operation.
	 * @param string $street Street used by this operation.
	 * @param string $country Country used by this operation.
	 * @return ?GeoCode Result of the operation.
	 */
	private function searchCache(
		string $id, 
		string $state, 
		string $city, 
		string $postalCode, 
		string $street = "", 
		string $country = ""
	): ?GeoCode { 
		$adb = PearDatabase::getInstance();

        $params = [$state, $city, $postalCode];
        $query = "SELECT lat, lng, IF(street='', 1, 0) AS approx FROM berli_map WHERE state=? AND city=? AND postalCode=?";

        if (trim($street) != '') {
            $query .= " AND street=?";
            $params[] = $street;
        }
        if (trim($country) != '') {
            $query .= " AND country=?";
            $params[] = $country;
        }

        $result = $adb->pquery($query, $params);

        if ($result && $adb->num_rows($result) > 0) {
            $row = $adb->fetch_array($result);
            return new GeoCode($row['lat'], $row['lng'], $row['approx']);
        }

        return null;
    }

    /**
     * Handles get geo code for the berlimap module.
     *
     * @param int|string $id CRM record identifier.
     * @param mixed $state State used by this operation.
     * @param mixed $city City used by this operation.
     * @param mixed $postalCode Postal code used by this operation.
     * @param mixed $street Street used by this operation.
     * @param mixed $country Country used by this operation.
     * @return mixed Result of the operation.
     */
    public function getGeoCode($id, $state, $city, $postalCode, $street = "", $country = "") {

        if (empty($city)) {
            // toDo error handling
            return null;
        }

        $geoCode = $this->searchCache($id, $state, $city, $postalCode, $street, $country);

        if ($geoCode) {
            return $geoCode;
        }

        if ($this->getOver24hlimit()) {
            return 'JS_OVER_24H_LIMIT';
        }

        return $this->retrieveGeoDataOnline($id, $state, $city, $postalCode, $street, $country);
    }

		/**
		 * Handles update cache for the berlimap module.
		 *
		 * @param array $location Location used by this operation.
		 * @param SimpleXMLElement $xml Xml used by this operation.
		 * @return ?GeoCode Result of the operation.
		 */
		private function updateCache(
			array $location, 
			SimpleXMLElement $xml
		): ?GeoCode {
		$adb = PearDatabase::getInstance();
		
		// Extract Latitude and Longitude
        $lat = (string)$xml->result->geometry->location->lat;
        $lng = (string)$xml->result->geometry->location->lng;
		// Unpack Location Array:
        list($id, $state, $city, $postalCode, $street, $country) = $location;
        // BERLIMAP_TRANSIENT_CENTER: search centres have no CRM record or cache foreign key.
        if ($id === '') { return new GeoCode($lat, $lng, empty($street)); }
		// Prepare and Execute SQL Query:
        // BERLIMAP_CACHE_REFRESH: retain updated positions after a record address changes.
        $query = "INSERT INTO berli_map (mapid, state, city, postalCode, country, street, lat, lng) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE state=VALUES(state),city=VALUES(city),postalCode=VALUES(postalCode),country=VALUES(country),street=VALUES(street),lat=VALUES(lat),lng=VALUES(lng)";
        $params = [$id, decode_html($state), decode_html($city), $postalCode, decode_html($country), decode_html($street), $lat, $lng];
        $result = $adb->pquery($query, $params);

        return $result ? new GeoCode($lat, $lng, empty($street)) : null;
    }

	/**
	 * Handles retrieve geo data online for the berlimap module.
	 *
	 * @param string $id CRM record identifier.
	 * @param string $state State used by this operation.
	 * @param string $city City used by this operation.
	 * @param string $postalCode Postal code used by this operation.
	 * @param string $street Street used by this operation.
	 * @param string $country Country used by this operation.
	 * @return GeoCode|string|null Result of the operation.
	 */
	private function retrieveGeoDataOnline(
		string $id, 
		string $state, 
		string $city, 
		string $postalCode, 
		string $street = "", 
		string $country = ""
	): GeoCode|string|null {
        $GoogleGeoApiKey = (Settings_Google_Module_Model::getGoogleGeoApikey() ?: getenv('GOOGLE_GEO_API_KEY'));
        if (empty($GoogleGeoApiKey)) {
            // toDo error handling
            return null;
        }

        $attempts = 0;
        $delay = 500000;

        while ($attempts < 10) {
            $address = "{$street}, {$postalCode}, {$city}, {$country}, {$state}";
            $requestUrl = $this->baseUrl . "&address=" . urlencode($address) . "&key=" . $GoogleGeoApiKey;

			try {
				$xml = simplexml_load_file($requestUrl);
				if ($xml === false) {
					// toDo error handling
				}
			} 
			catch (Exception $e) {
				// toDo error handling
				return null;
			}

            $status = (string)$xml->status;

            if ($status == 'OK') {
                return $this->updateCache([$id, $state, $city, $postalCode, $street, $country], $xml);
            } 
			elseif ($status == 'OVER_QUERY_LIMIT') {
                $delay += 200000;
                $attempts++;
                if ($attempts >= 10) {
                    $this->setOver24hlimit(true);
                    return 'JS_OVER_24H_LIMIT';
                }
            } 
			elseif ($status == 'ZERO_RESULTS') {
                return $this->tryAlternativeAddressFormat($id, $state, $city, $postalCode);
            } 
			else {
                // toDO error handling
                return null;
            }

            usleep($delay);
        }
    }

    /**
     * Handles try alternative address format for the berlimap module.
     *
     * @param int|string $id CRM record identifier.
     * @param mixed $state State used by this operation.
     * @param mixed $city City used by this operation.
     * @param mixed $postalCode Postal code used by this operation.
     * @return mixed Result of the operation.
     */
    private function tryAlternativeAddressFormat($id, $state, $city, $postalCode) {

        $GoogleGeoApiKey = (Settings_Google_Module_Model::getGoogleGeoApikey() ?: getenv('GOOGLE_GEO_API_KEY'));
        $requestUrl = $this->baseUrl . "&address=" . urlencode("$postalCode, $city, $state") . "&key=" . $GoogleGeoApiKey;
		try {
			$xml = simplexml_load_file($requestUrl);
			if ($xml === false) {
				// toDO error handling
			}
		} 
		catch (Exception $e) {
			// toDO error handling
			return null;
		}
        if ($xml && (string)$xml->status == 'OK') {
            return $this->updateCache([$id, $state, $city, $postalCode, "", ""], $xml);
        }

        return null;
    }
}
?>