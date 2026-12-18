<?php

use horstoeko\zugferd\ZugferdDocumentBuilder;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\Validator\Constraints\Iban;
use Symfony\Component\Validator\Validation;

final class Invoice_SelfBilling
{
    const IBAN_FIELD = 'selfbilling_iban';

    public static function populateParties(
        ZugferdDocumentBuilder $document,
        int $accountId,
        array $seller,
        array $company,
        string $buyerEmail,
        string $invoiceNumber,
        string $purchaseOrder
    ): string {
        $db = PearDatabase::getInstance();
        $iban = '';
        if ($accountId > 0 && in_array(self::IBAN_FIELD, $db->getColumnNames('vtiger_account'), true)) {
            $result = $db->pquery('SELECT selfbilling_iban FROM vtiger_account WHERE accountid = ?', [$accountId]);
            if ($result && $db->num_rows($result)) {
                $iban = strtoupper(preg_replace('/\s+/u', '', (string) $db->query_result($result, 0, self::IBAN_FIELD)));
            }
        }
        if ($iban === '' || count(Validation::createValidator()->validate($iban, new Iban())) > 0) {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_IBAN_REQUIRED', 'Invoice'));
        }

        $seller = array_map(static fn ($value) => trim((string) $value), $seller);
        $buyer = array_map(static fn ($key) => trim(decode_html((string) ($company[$key] ?? ''))),
            ['organizationname', 'address', 'code', 'city', 'country', 'vatid', 'tax_id', 'management']);
        [$buyerName, $buyerStreet, $buyerPostcode, $buyerCity, $buyerCountry, $buyerTax, $buyerVat, $management] = $buyer;
        $sellerCountry = self::country($seller['country']);
        $buyerCountry = self::country($buyerCountry);
        $buyerEmail = trim(decode_html($buyerEmail));
        if (in_array('', [$seller['name'], $seller['street'], $seller['postcode'], $seller['city'], $sellerCountry], true)
            || !filter_var($seller['email'], FILTER_VALIDATE_EMAIL)
            || strlen(preg_replace('/\D/', '', $seller['phone'])) < 3) {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_SELLER_DATA', 'Invoice'));
        }
        if (in_array('', [$buyerName, $buyerStreet, $buyerPostcode, $buyerCity, $buyerCountry], true)
            || !filter_var($buyerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_BUYER_DATA', 'Invoice'));
        }

        $tax = strtoupper(preg_replace('/\s+/u', '', $seller['tax']));
        if (self::isVatId($tax)) {
            $taxScheme = 'VA';
        } elseif ($sellerCountry === 'DE' && preg_match('/^(?:[0-9]{10,13}|[0-9]{2,3}\/[0-9]{3}\/[0-9]{4,5})$/D', $tax)) {
            $taxScheme = 'FC';
        } else {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_SELLER_TAX', 'Invoice'));
        }

        $purchaseOrder = trim(decode_html($purchaseOrder));
        $document->addDocumentNote('Gutschrift')
            ->setDocumentSeller($seller['name'])
            ->setDocumentSellerAddress($seller['street'], null, null, $seller['postcode'], $seller['city'], $sellerCountry)
            ->setDocumentSellerContact($seller['name'], null, $seller['phone'], null, $seller['email'])
            ->setDocumentSellerCommunication('EM', $seller['email'])
            ->addDocumentSellerTaxRegistration($taxScheme, $tax)
            ->setDocumentBuyer($buyerName)
            ->setDocumentBuyerAddress($buyerStreet, null, null, $buyerPostcode, $buyerCity, $buyerCountry)
            ->setDocumentBuyerCommunication('EM', $buyerEmail)
            ->setDocumentBuyerReference($purchaseOrder === '' ? $invoiceNumber : $purchaseOrder)
            ->addDocumentPaymentMeanToCreditTransferNonSepa($iban, $seller['name'], null, null, $invoiceNumber);

        if ($purchaseOrder !== '') {
            $document->setDocumentBuyerOrderReferencedDocument($purchaseOrder, null);
        }
        $buyerVat = strtoupper(preg_replace('/\s+/u', '', $buyerVat));
        if (self::isVatId($buyerVat)) {
            $document->addDocumentBuyerTaxRegistration('VA', $buyerVat);
        }
        if ($management !== '' || $buyerTax !== '') {
            $document->addDocumentNote(implode(' | ', array_filter([$buyerName, $management, $buyerTax])), null, 'AIQ');
        }

        return $iban;
    }

    public static function date(string $value, string $label): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value || $value < '0001-01-01') {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_INVALID_DATE', 'Invoice') . ' ' . vtranslate($label, 'Invoice'));
        }
        return $date;
    }

    public static function currency(string $code): string
    {
        if (!Currencies::exists($code)) {
            throw new RuntimeException(vtranslate('LBL_SELF_BILLING_CURRENCY', 'Invoice'));
        }
        return $code;
    }

    private static function country(string $value): string
    {
        if (Countries::exists(strtoupper($value))) {
            return strtoupper($value);
        }
        foreach (['de', 'en'] as $locale) {
            foreach (Countries::getNames($locale) as $code => $name) {
                if (mb_strtolower($name) === mb_strtolower($value)) {
                    return $code;
                }
            }
        }
        return '';
    }

    private static function isVatId(string $value): bool
    {
        if (str_starts_with($value, 'DE')) {
            return preg_match('/^DE[0-9]{9}$/D', $value) === 1;
        }
        return preg_match('/^[A-Z]{2}[A-Z0-9]{2,12}$/D', $value) === 1
            && (Countries::exists(substr($value, 0, 2)) || in_array(substr($value, 0, 2), ['EL', 'XI'], true));
    }
}
