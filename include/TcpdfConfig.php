<?php

// Keep TCPDF defaults in its autoconfiguration while setting the CRM-wide footer margin.
define('K_TCPDF_EXTERNAL_CONFIG', true);
define('PDF_MARGIN_FOOTER', 40);

// Retain the image scale and timezone of the skipped TCPDF package configuration.
define('PDF_IMAGE_SCALE_RATIO', 1.25);
define('K_TIMEZONE', 'UTC');
