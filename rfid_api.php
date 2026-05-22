<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

function fetchStudentByRfid(string $rfidTag): array
{
    $url = 'https://ilearn-dmsf.academy/api_student_rfid.php';
    $token = 'iLearn_b8e56da3023e96e2b8a993d0c6b3cc5583a6387cf0005d2f8f15f0ceb349a63072ea4e8cfbcbe7fa';

    $rfidTag = trim($rfidTag);

    if ($rfidTag === '') {
        return [
            'success' => false,
            'message' => 'RFID tag is required.'
        ];
    }

    $postFields = http_build_query([
        'rfid_tag' => $rfidTag
    ]);

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'
        ],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

    curl_close($ch);

    if ($response === false) {
        return [
            'success' => false,
            'message' => 'API request failed: ' . $curlError,
            'curl_errno' => $curlErrno,
            'http_code' => $httpCode
        ];
    }

    $trimmedResponse = trim($response);

    if ($trimmedResponse === '') {
        return [
            'success' => false,
            'message' => 'API returned an empty response.',
            'http_code' => $httpCode,
            'content_type' => $contentType
        ];
    }

    $decoded = json_decode($trimmedResponse, true);
    $jsonError = json_last_error();
    $jsonErrorMsg = json_last_error_msg();

    if (!is_array($decoded)) {
        return [
            'success' => false,
            'message' => 'Invalid API response.',
            'http_code' => $httpCode,
            'content_type' => $contentType,
            'json_error' => $jsonError,
            'json_error_message' => $jsonErrorMsg,
            'debug_response' => $trimmedResponse
        ];
    }

    if (($decoded['status'] ?? '') === 'success' && isset($decoded['data']) && is_array($decoded['data'])) {
        return [
            'success' => true,
            'message' => $decoded['message'] ?? 'Student found.',
            'http_code' => $httpCode,
            'data' => [
                'student_fullname'   => $decoded['data']['student_fullname'] ?? '',
                'student_course'     => $decoded['data']['student_course'] ?? '',
                'student_year_level' => $decoded['data']['student_year_level'] ?? '',
                'student_section'    => $decoded['data']['student_section'] ?? '',
            ],
            'raw_response' => $decoded
        ];
    }

    return [
        'success' => false,
        'message' => $decoded['message'] ?? 'Student lookup failed.',
        'error_code' => $decoded['code'] ?? null,
        'http_code' => $httpCode,
        'content_type' => $contentType,
        'raw_response' => $decoded
    ];
}

/*
|--------------------------------------------------------------------------
| OPTIONAL BROWSER TEST MODE
|--------------------------------------------------------------------------
| Pwede nimo ni i-open sa browser:
| http://192.168.192.137/dmsf_lrc/rfid_api.php?rfid=123456
|--------------------------------------------------------------------------
*/

if (isset($_GET['rfid'])) {
    header('Content-Type: application/json');
    echo json_encode(fetchStudentByRfid($_GET['rfid']), JSON_PRETTY_PRINT);
    exit;
}
?>