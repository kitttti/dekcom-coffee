<?php
/**
 * Standard Thai QR Payment / EMVCo PromptPay Payload Generator (CRC-16/CCITT-FALSE)
 */
function promptpay_payload(string $target, ?float $amount = null): string
{
    $id = preg_replace('/\D/', '', $target);
    if (strlen($id) === 10 && $id[0] === '0') {
        // Mobile number -> 0066 + 9 digits
        $formattedAcc = '0066' . substr($id, 1);
        $subTag = '01';
    } elseif (strlen($id) === 13) {
        // National ID / Tax ID
        $formattedAcc = $id;
        $subTag = '02';
    } else {
        // E-Wallet ID (15 digits, e.g. 004999...) or Bank Account
        $formattedAcc = $id;
        $subTag = '03';
    }

    $tlv = function (string $tag, string $val): string {
        return $tag . str_pad((string)strlen($val), 2, '0', STR_PAD_LEFT) . $val;
    };

    $merchantInfo = $tlv('00', 'A000000677010111') . $tlv($subTag, $formattedAcc);

    $data = [
        $tlv('00', '01'),
        $tlv('01', $amount !== null && $amount > 0 ? '12' : '11'),
        $tlv('29', $merchantInfo),
        $tlv('53', '764'),
        $tlv('58', 'TH'),
    ];

    if ($amount !== null && $amount > 0) {
        $data[] = $tlv('54', number_format($amount, 2, '.', ''));
    }

    $raw = implode('', $data) . '6304';
    return $raw . promptpay_crc16($raw);
}

function promptpay_crc16(string $str): string
{
    $crc = 0xFFFF;
    $len = strlen($str);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= (ord($str[$i]) << 8);
        for ($j = 0; $j < 8; $j++) {
            if ($crc & 0x8000) {
                $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
            } else {
                $crc = ($crc << 1) & 0xFFFF;
            }
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}
