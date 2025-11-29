<?php
session_start();
include __DIR__ . '/../../config/db_connect.php';

require_once __DIR__ . '/../../vendor/autoload.php'; // For Spomky-Labs/otphp
use OTPHP\TOTP;
use OTPHP\Factory;

if (!isset($_SESSION['user'])) {
    header("Location: ../../index.php");
    exit;
}
$userId = $_SESSION['user']['userId'];

// Fetch user details
$stmt = $conn->prepare("SELECT * FROM users WHERE userId = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Decode JSON fields
$user['emails'] = is_string($user['email']) ? json_decode($user['email'], true) : $user['email'];
$user['emails'] = $user['emails'] ?: [$user['email']];
$user['phones'] = is_string($user['phone']) ? json_decode($user['phone'], true) : [];
$user['addresses'] = is_string($user['address']) ? json_decode($user['address'], true) : [];
$user['notification_prefs'] = is_string($user['notification_prefs']) ? json_decode($user['notification_prefs'], true) : [];

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $section = $_POST['section'] ?? '';

    // Initialize variables with existing user data to avoid overwriting
    $first_name = $user['first_name'] ?? '';
    $second_name = $user['second_name'] ?? '';
    $emails = is_string($user['email']) ? json_decode($user['email'], true) : $user['emails'];
    $emails = $emails ?: [$user['email']];
    $phones = is_string($user['phone']) ? json_decode($user['phone'], true) : [];
    $addresses = is_string($user['address']) ? json_decode($user['address'], true) : [];
    $country = $user['country'] ?? '';
    $avatarPath = $user['avatar'] ?? 'public/img/default-image.jpg';
    $notificationPrefs = is_string($user['notification_prefs']) ? json_decode($user['notification_prefs'], true) : [];
    $disableMemory = $user['disable_memory'] ?? 0;
    $enable2FA = $user['enable_2fa'] ?? 0;
    $twoFASecret = $user['two_fa_secret'] ?? null;

    if ($section === 'profile') {
        $first_name = trim($_POST['first_name'] ?? '');
        $second_name = trim($_POST['second_name'] ?? '');
        $emails = array_filter(array_map('trim', $_POST['emails'] ?? []));
        $phones = array_filter(array_map('trim', $_POST['phones'] ?? []));
        $addresses = array_filter(array_map('trim', $_POST['addresses'] ?? []));
        $country = $_POST['country'] ?? '';
        $avatar = $_FILES['avatar'] ?? null;
        $deleteAvatar = isset($_POST['deleteAvatar']) ? true : false;

        // Profile-specific validations
        if (empty($first_name)) $errors[] = "First name is required.";
        if (empty($second_name)) $errors[] = "Second name is required.";
        foreach ($emails as $email) {
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Valid email is required for all entries.";
                break;
            }
        }
        foreach ($phones as $phone) {
            if ($phone && !preg_match('/^[0-9]{10,15}$/', $phone)) {
                $errors[] = "Phone numbers must be 10-15 digits.";
                break;
            }
        }
        foreach ($addresses as $address) {
            if ($address && strlen($address) > 255) {
                $errors[] = "Addresses must not exceed 255 characters.";
                break;
            }
        }
        if ($country && !in_array($country, array_column(getCountries(), 'code'))) {
            $errors[] = "Invalid country selected.";
        }
        if ($avatar && $avatar['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($avatar['error'] !== UPLOAD_ERR_OK) {
                $errors[] = "Error uploading avatar.";
            } elseif ($avatar['size'] > 5 * 1024 * 1024) {
                $errors[] = "Avatar size must not exceed 5MB.";
            } elseif (!in_array($avatar['type'], ['image/jpeg', 'image/png', 'image/gif'])) {
                $errors[] = "Only JPEG, PNG, and GIF images are allowed.";
            }
        }

        // Country change verification
        if (!empty($country) && $country !== $user['country']) {
            $verificationCode = $_POST['country_verification'] ?? '';
            $expectedCode = $_SESSION['country_verification_code'] ?? '';
            
            if (empty($verificationCode)) {
                // Generate new verification code if not already pending
                if (!isset($_SESSION['country_verification_code'])) {
                    $_SESSION['country_verification_code'] = sprintf("%06d", mt_rand(100000, 999999));
                    $_SESSION['country_verification_expires'] = time() + 600; // 10 minutes
                    $_SESSION['pending_country'] = $country;
                    
                    // Send verification email
                    $primaryEmail = is_array($user['emails']) ? $user['emails'][0] : $user['email'];
                    $message = "Your verification code for changing country is: " . $_SESSION['country_verification_code'];

                    mail($primaryEmail, "Country Change Verification", $message);
                    // On localhost or when mail fails, keep a debug copy so verification still works.
                    $sent = false;
                    // If running on a local dev server, do not call mail() — show code in UI for testing.
                    if (in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'])) {
                        $_SESSION['country_verification_debug'] = $_SESSION['country_verification_code'];
                        $sent = true;
                    } else {
                        // Suppress PHP warning and try to send real mail in production.
                        $headers = "From: no-reply@newspulse.com\r\nReply-To: no-reply@newspulse.com\r\n";
                        $sent = @mail($primaryEmail, "Country Change Verification", $message, $headers);
                    }
                    if (!$sent) {
                        // Log failure and provide a development fallback so user can still verify.
                        error_log("Country change verification mail failed to send to {$primaryEmail} on {$_SERVER['SERVER_NAME']}");
                        // store debug code in session; in production you might remove or restrict this.
                        $_SESSION['country_verification_debug'] = $_SESSION['country_verification_code'];
                    }
                }
                
                $errors[] = "country_verification_required";
                $country = $user['country']; // Keep old country until verified
            } elseif ($verificationCode !== $expectedCode || time() > $_SESSION['country_verification_expires']) {
                $errors[] = "Invalid or expired verification code";
                $country = $user['country']; // Keep old country
            } else {
                // Verification successful, clear verification data
                unset($_SESSION['country_verification_code']);
                unset($_SESSION['country_verification_expires']);
                unset($_SESSION['pending_country']);
            }
        }
        // Handle avatar upload
        if ($deleteAvatar && $user['avatar'] && $user['avatar'] !== 'public/img/default-image.jpg') {
            $oldAvatarPath = __DIR__ . '/../../public/' . $user['avatar'];
            if (file_exists($oldAvatarPath)) {
                if (!unlink($oldAvatarPath)) {
                    error_log("Failed to delete old avatar: $oldAvatarPath");
                }
            }
            $avatarPath = 'public/img/default-image.jpg';
        } elseif ($avatar && $avatar['error'] === UPLOAD_ERR_OK) {
            $targetDir = __DIR__ . '/../../public/uploads/';
            if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
                $errors[] = "Failed to create uploads directory.";
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($avatar['tmp_name']);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
                if (!isset($allowed[$mime])) {
                    $errors[] = "Only JPEG, PNG, and GIF images are allowed.";
                } else {
                    $ext = $allowed[$mime];
                    $avatarName = uniqid('avatar_') . '.' . $ext;
                    $targetFile = $targetDir . $avatarName;
                    if (move_uploaded_file($avatar['tmp_name'], $targetFile)) {
                        $avatarPath = 'public/uploads/' . $avatarName;
                        if ($user['avatar'] && $user['avatar'] !== 'public/img/default-image.jpg' && file_exists(__DIR__ . '/../../public/' . $user['avatar'])) {
                            if (!unlink(__DIR__ . '/../../public/' . $user['avatar'])) {
                                error_log("Failed to delete old avatar: " . __DIR__ . '/../../public/' . $user['avatar']);
                            }
                        }
                    } else {
                        error_log("Failed to move uploaded file to $targetFile: " . print_r($avatar, true));
                        $errors[] = "Failed to upload avatar.";
                    }
                }
            }
        }
    } elseif ($section === 'security') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $enable2FA = isset($_POST['enable_2fa']) ? 1 : 0;
        $twoFACode = $_POST['two_fa_code'] ?? '';

        // Security-specific validations
        if (!password_verify($currentPassword, $user['passwordHash'])) {
            $errors[] = "Current password is incorrect.";
        }
        if (!empty($newPassword) || !empty($confirmPassword)) {
            if (strlen($newPassword) < 8) {
                $errors[] = "New password must be at least 8 characters.";
            }
            if ($newPassword !== $confirmPassword) {
                $errors[] = "Passwords do not match.";
            }
        }
        if ($enable2FA && $user['enable_2fa'] == 0) {
            $newTwoFASecret = TOTP::create()->getSecret();
            $totpForVerify = TOTP::create($newTwoFASecret);
            if (!$twoFACode || !$totpForVerify->verify($twoFACode)) {
                $errors[] = "Invalid 2FA code.";
            } else {
                $totpForQr = TOTP::create($newTwoFASecret);
                $totpForQr->setLabel($_SESSION['user']['email']);
                $otpAuthUrl = $totpForQr->getProvisioningUri();
                $twoFASecretForDisplay = $newTwoFASecret;
            }
        } elseif (!$enable2FA && $user['enable_2fa'] == 1) {
            $newTwoFASecret = null;
        }
    } elseif ($section === 'notifications') {
        $notificationPrefs = $_POST['notifications'] ?? [];
    } elseif ($section === 'data') {
        $disableMemory = isset($_POST['disable_memory']) ? 1 : 0;
    }

    // Update database if no errors
    if (empty($errors)) {
        $emailJson = json_encode($emails);
        $phoneJson = json_encode($phones);
        $addressJson = json_encode($addresses);
        $notificationPrefsJson = json_encode($notificationPrefs);
        $twoFASecret = $enable2FA ? ($user['two_fa_secret'] ?? ($newTwoFASecret ?? TOTP::create()->getSecret())) : null;

        $stmt = $conn->prepare("UPDATE users SET first_name = ?, second_name = ?, email = ?, phone = ?, address = ?, country = ?, avatar = ?, enable_2fa = ?, two_fa_secret = ?, notification_prefs = ?, disable_memory = ? WHERE userId = ?");
        $stmt->bind_param('sssssssisssi', $first_name, $second_name, $emailJson, $phoneJson, $addressJson, $country, $avatarPath, $enable2FA, $twoFASecret, $notificationPrefsJson, $disableMemory, $userId);
        if (!$stmt->execute()) {
            error_log("Failed to update user settings: " . $stmt->error);
            $errors[] = "Failed to update settings.";
        } else {
            $success = "Settings updated successfully.";
            $_SESSION['user'] = array_merge($_SESSION['user'], [
                'first_name' => $first_name,
                'second_name' => $second_name,
                'email' => $emailJson,
                'phone' => $phoneJson,
                'address' => $addressJson,
                'country' => $country,
                'avatar' => $avatarPath,
                'enable_2fa' => $enable2FA,
                'two_fa_secret' => $twoFASecret,
                'notification_prefs' => $notificationPrefsJson,
                'disable_memory' => $disableMemory
            ]);
            if ($section === 'security' && !empty($newPassword)) {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $updatePassStmt = $conn->prepare("UPDATE users SET passwordHash = ? WHERE userId = ?");
                $updatePassStmt->bind_param('si', $hashedPassword, $userId);
                $updatePassStmt->execute();
                $updatePassStmt->close();
            }
        }
        $stmt->close();
    }
}

function getCountries() {
    return [
        ['code' => 'AF', 'name' => 'Afghanistan'], ['code' => 'AL', 'name' => 'Albania'], ['code' => 'DZ', 'name' => 'Algeria'],
        ['code' => 'AS', 'name' => 'American Samoa'], ['code' => 'AD', 'name' => 'Andorra'], ['code' => 'AO', 'name' => 'Angola'],
        ['code' => 'AI', 'name' => 'Anguilla'], ['code' => 'AQ', 'name' => 'Antarctica'], ['code' => 'AG', 'name' => 'Antigua and Barbuda'],
        ['code' => 'AR', 'name' => 'Argentina'], ['code' => 'AM', 'name' => 'Armenia'], ['code' => 'AW', 'name' => 'Aruba'],
        ['code' => 'AU', 'name' => 'Australia'], ['code' => 'AT', 'name' => 'Austria'], ['code' => 'AZ', 'name' => 'Azerbaijan'],
        ['code' => 'BS', 'name' => 'Bahamas'], ['code' => 'BH', 'name' => 'Bahrain'], ['code' => 'BD', 'name' => 'Bangladesh'],
        ['code' => 'BB', 'name' => 'Barbados'], ['code' => 'BY', 'name' => 'Belarus'], ['code' => 'BE', 'name' => 'Belgium'],
        ['code' => 'BZ', 'name' => 'Belize'], ['code' => 'BJ', 'name' => 'Benin'], ['code' => 'BM', 'name' => 'Bermuda'],
        ['code' => 'BT', 'name' => 'Bhutan'], ['code' => 'BO', 'name' => 'Bolivia'], ['code' => 'BA', 'name' => 'Bosnia and Herzegovina'],
        ['code' => 'BW', 'name' => 'Botswana'], ['code' => 'BV', 'name' => 'Bouvet Island'], ['code' => 'BR', 'name' => 'Brazil'],
        ['code' => 'IO', 'name' => 'British Indian Ocean Territory'], ['code' => 'BN', 'name' => 'Brunei Darussalam'],
        ['code' => 'BG', 'name' => 'Bulgaria'], ['code' => 'BF', 'name' => 'Burkina Faso'], ['code' => 'BI', 'name' => 'Burundi'],
        ['code' => 'KH', 'name' => 'Cambodia'], ['code' => 'CM', 'name' => 'Cameroon'], ['code' => 'CA', 'name' => 'Canada'],
        ['code' => 'CV', 'name' => 'Cape Verde'], ['code' => 'KY', 'name' => 'Cayman Islands'], ['code' => 'CF', 'name' => 'Central African Republic'],
        ['code' => 'TD', 'name' => 'Chad'], ['code' => 'CL', 'name' => 'Chile'], ['code' => 'CN', 'name' => 'China'],
        ['code' => 'CX', 'name' => 'Christmas Island'], ['code' => 'CC', 'name' => 'Cocos (Keeling) Islands'], ['code' => 'CO', 'name' => 'Colombia'],
        ['code' => 'KM', 'name' => 'Comoros'], ['code' => 'CG', 'name' => 'Congo'], ['code' => 'CD', 'name' => 'Congo, The Democratic Republic of The'],
        ['code' => 'CK', 'name' => 'Cook Islands'], ['code' => 'CR', 'name' => 'Costa Rica'], ['code' => 'CI', 'name' => "Côte d'Ivoire"],
        ['code' => 'HR', 'name' => 'Croatia'], ['code' => 'CU', 'name' => 'Cuba'], ['code' => 'CY', 'name' => 'Cyprus'],
        ['code' => 'CZ', 'name' => 'Czech Republic'], ['code' => 'DK', 'name' => 'Denmark'], ['code' => 'DJ', 'name' => 'Djibouti'],
        ['code' => 'DM', 'name' => 'Dominica'], ['code' => 'DO', 'name' => 'Dominican Republic'], ['code' => 'EC', 'name' => 'Ecuador'],
        ['code' => 'EG', 'name' => 'Egypt'], ['code' => 'SV', 'name' => 'El Salvador'], ['code' => 'GQ', 'name' => 'Equatorial Guinea'],
        ['code' => 'ER', 'name' => 'Eritrea'], ['code' => 'EE', 'name' => 'Estonia'], ['code' => 'ET', 'name' => 'Ethiopia'],
        ['code' => 'FK', 'name' => 'Falkland Islands (Malvinas)'], ['code' => 'FO', 'name' => 'Faroe Islands'], ['code' => 'FJ', 'name' => 'Fiji'],
        ['code' => 'FI', 'name' => 'Finland'], ['code' => 'FR', 'name' => 'France'], ['code' => 'GF', 'name' => 'French Guiana'],
        ['code' => 'PF', 'name' => 'French Polynesia'], ['code' => 'GA', 'name' => 'Gabon'], ['code' => 'GM', 'name' => 'Gambia'],
        ['code' => 'GE', 'name' => 'Georgia'], ['code' => 'DE', 'name' => 'Germany'], ['code' => 'GH', 'name' => 'Ghana'],
        ['code' => 'GI', 'name' => 'Gibraltar'], ['code' => 'GR', 'name' => 'Greece'], ['code' => 'GL', 'name' => 'Greenland'],
        ['code' => 'GD', 'name' => 'Grenada'], ['code' => 'GP', 'name' => 'Guadeloupe'], ['code' => 'GU', 'name' => 'Guam'],
        ['code' => 'GT', 'name' => 'Guatemala'], ['code' => 'GG', 'name' => 'Guernsey'], ['code' => 'GN', 'name' => 'Guinea'],
        ['code' => 'GW', 'name' => 'Guinea-Bissau'], ['code' => 'GY', 'name' => 'Guyana'], ['code' => 'HT', 'name' => 'Haiti'],
        ['code' => 'HM', 'name' => 'Heard Island and Mcdonald Islands'], ['code' => 'VA', 'name' => 'Holy See (Vatican City State)'],
        ['code' => 'HN', 'name' => 'Honduras'], ['code' => 'HK', 'name' => 'Hong Kong'], ['code' => 'HU', 'name' => 'Hungary'],
        ['code' => 'IS', 'name' => 'Iceland'], ['code' => 'IN', 'name' => 'India'], ['code' => 'ID', 'name' => 'Indonesia'],
        ['code' => 'IR', 'name' => 'Iran, Islamic Republic of'], ['code' => 'IQ', 'name' => 'Iraq'], ['code' => 'IE', 'name' => 'Ireland'],
        ['code' => 'IM', 'name' => 'Isle of Man'], ['code' => 'IL', 'name' => 'Israel'], ['code' => 'IT', 'name' => 'Italy'],
        ['code' => 'JM', 'name' => 'Jamaica'], ['code' => 'JP', 'name' => 'Japan'], ['code' => 'JE', 'name' => 'Jersey'],
        ['code' => 'JO', 'name' => 'Jordan'], ['code' => 'KZ', 'name' => 'Kazakhstan'], ['code' => 'KE', 'name' => 'Kenya'],
        ['code' => 'KI', 'name' => 'Kiribati'], ['code' => 'KP', 'name' => "Korea, Democratic People's Republic of"], ['code' => 'KR', 'name' => 'Korea, Republic of'],
        ['code' => 'KW', 'name' => 'Kuwait'], ['code' => 'KG', 'name' => 'Kyrgyzstan'], ['code' => 'LA', 'name' => "Lao People's Democratic Republic"],
        ['code' => 'LV', 'name' => 'Latvia'], ['code' => 'LB', 'name' => 'Lebanon'], ['code' => 'LS', 'name' => 'Lesotho'],
        ['code' => 'LR', 'name' => 'Liberia'], ['code' => 'LY', 'name' => 'Libyan Arab Jamahiriya'], ['code' => 'LI', 'name' => 'Liechtenstein'],
        ['code' => 'LT', 'name' => 'Lithuania'], ['code' => 'LU', 'name' => 'Luxembourg'], ['code' => 'MO', 'name' => 'Macao'],
        ['code' => 'MK', 'name' => 'Macedonia, The Former Yugoslav Republic of'], ['code' => 'MG', 'name' => 'Madagascar'],
        ['code' => 'MW', 'name' => 'Malawi'], ['code' => 'MY', 'name' => 'Malaysia'], ['code' => 'MV', 'name' => 'Maldives'],
        ['code' => 'ML', 'name' => 'Mali'], ['code' => 'MT', 'name' => 'Malta'], ['code' => 'MH', 'name' => 'Marshall Islands'],
        ['code' => 'MQ', 'name' => 'Martinique'], ['code' => 'MR', 'name' => 'Mauritania'], ['code' => 'MU', 'name' => 'Mauritius'],
        ['code' => 'YT', 'name' => 'Mayotte'], ['code' => 'MX', 'name' => 'Mexico'], ['code' => 'FM', 'name' => 'Micronesia, Federated States of'],
        ['code' => 'MD', 'name' => 'Moldova, Republic of'], ['code' => 'MC', 'name' => 'Monaco'], ['code' => 'MN', 'name' => 'Mongolia'],
        ['code' => 'ME', 'name' => 'Montenegro'], ['code' => 'MS', 'name' => 'Montserrat'], ['code' => 'MA', 'name' => 'Morocco'],
        ['code' => 'MZ', 'name' => 'Mozambique'], ['code' => 'MM', 'name' => 'Myanmar'], ['code' => 'NA', 'name' => 'Namibia'],
        ['code' => 'NR', 'name' => 'Nauru'], ['code' => 'NP', 'name' => 'Nepal'], ['code' => 'NL', 'name' => 'Netherlands'],
        ['code' => 'AN', 'name' => 'Netherlands Antilles'], ['code' => 'NC', 'name' => 'New Caledonia'], ['code' => 'NZ', 'name' => 'New Zealand'],
        ['code' => 'NI', 'name' => 'Nicaragua'], ['code' => 'NE', 'name' => 'Niger'], ['code' => 'NG', 'name' => 'Nigeria'],
        ['code' => 'NU', 'name' => 'Niue'], ['code' => 'NF', 'name' => 'Norfolk Island'], ['code' => 'MP', 'name' => 'Northern Mariana Islands'],
        ['code' => 'NO', 'name' => 'Norway'], ['code' => 'OM', 'name' => 'Oman'], ['code' => 'PK', 'name' => 'Pakistan'],
        ['code' => 'PW', 'name' => 'Palau'], ['code' => 'PS', 'name' => 'Palestinian Territory, Occupied'], ['code' => 'PA', 'name' => 'Panama'],
        ['code' => 'PG', 'name' => 'Papua New Guinea'], ['code' => 'PY', 'name' => 'Paraguay'], ['code' => 'PE', 'name' => 'Peru'],
        ['code' => 'PH', 'name' => 'Philippines'], ['code' => 'PN', 'name' => 'Pitcairn'], ['code' => 'PL', 'name' => 'Poland'],
        ['code' => 'PT', 'name' => 'Portugal'], ['code' => 'PR', 'name' => 'Puerto Rico'], ['code' => 'QA', 'name' => 'Qatar'],
        ['code' => 'RE', 'name' => 'Réunion'], ['code' => 'RO', 'name' => 'Romania'], ['code' => 'RU', 'name' => 'Russian Federation'],
        ['code' => 'RW', 'name' => 'Rwanda'], ['code' => 'BL', 'name' => 'Saint Barthélemy'], ['code' => 'SH', 'name' => 'Saint Helena'],
        ['code' => 'KN', 'name' => 'Saint Kitts and Nevis'], ['code' => 'LC', 'name' => 'Saint Lucia'], ['code' => 'MF', 'name' => 'Saint Martin'],
        ['code' => 'PM', 'name' => 'Saint Pierre and Miquelon'], ['code' => 'VC', 'name' => 'Saint Vincent and The Grenadines'],
        ['code' => 'WS', 'name' => 'Samoa'], ['code' => 'SM', 'name' => 'San Marino'], ['code' => 'ST', 'name' => 'Sao Tome and Principe'],
        ['code' => 'SA', 'name' => 'Saudi Arabia'], ['code' => 'SN', 'name' => 'Senegal'], ['code' => 'RS', 'name' => 'Serbia'],
        ['code' => 'SC', 'name' => 'Seychelles'], ['code' => 'SL', 'name' => 'Sierra Leone'], ['code' => 'SG', 'name' => 'Singapore'],
        ['code' => 'SK', 'name' => 'Slovakia'], ['code' => 'SI', 'name' => 'Slovenia'], ['code' => 'SB', 'name' => 'Solomon Islands'],
        ['code' => 'SO', 'name' => 'Somalia'], ['code' => 'ZA', 'name' => 'South Africa'], ['code' => 'GS', 'name' => 'South Georgia and The South Sandwich Islands'],
        ['code' => 'ES', 'name' => 'Spain'], ['code' => 'LK', 'name' => 'Sri Lanka'], ['code' => 'SD', 'name' => 'Sudan'],
        ['code' => 'SR', 'name' => 'Suriname'], ['code' => 'SJ', 'name' => 'Svalbard and Jan Mayen'], ['code' => 'SZ', 'name' => 'Swaziland'],
        ['code' => 'SE', 'name' => 'Sweden'], ['code' => 'CH', 'name' => 'Switzerland'], ['code' => 'SY', 'name' => 'Syrian Arab Republic'],
        ['code' => 'TW', 'name' => 'Taiwan'], ['code' => 'TJ', 'name' => 'Tajikistan'], ['code' => 'TZ', 'name' => 'Tanzania, United Republic of'],
        ['code' => 'TH', 'name' => 'Thailand'], ['code' => 'TL', 'name' => 'Timor-Leste'], ['code' => 'TG', 'name' => 'Togo'],
        ['code' => 'TK', 'name' => 'Tokelau'], ['code' => 'TO', 'name' => 'Tonga'], ['code' => 'TT', 'name' => 'Trinidad and Tobago'],
        ['code' => 'TN', 'name' => 'Tunisia'], ['code' => 'TR', 'name' => 'Turkey'], ['code' => 'TM', 'name' => 'Turkmenistan'],
        ['code' => 'TC', 'name' => 'Turks and Caicos Islands'], ['code' => 'TV', 'name' => 'Tuvalu'], ['code' => 'UG', 'name' => 'Uganda'],
        ['code' => 'UA', 'name' => 'Ukraine'], ['code' => 'AE', 'name' => 'United Arab Emirates'], ['code' => 'GB', 'name' => 'United Kingdom'],
        ['code' => 'US', 'name' => 'United States'], ['code' => 'UY', 'name' => 'Uruguay'], ['code' => 'UZ', 'name' => 'Uzbekistan'],
        ['code' => 'VU', 'name' => 'Vanuatu'], ['code' => 'VE', 'name' => 'Venezuela'], ['code' => 'VN', 'name' => 'Viet Nam'],
        ['code' => 'VG', 'name' => 'Virgin Islands, British'], ['code' => 'VI', 'name' => 'Virgin Islands, U.S.'], ['code' => 'WF', 'name' => 'Wallis and Futuna'],
        ['code' => 'EH', 'name' => 'Western Sahara'], ['code' => 'YE', 'name' => 'Yemen'], ['code' => 'ZM', 'name' => 'Zambia'],
        ['code' => 'ZW', 'name' => 'Zimbabwe']
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - NewsPulse</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/settings.css">
    <link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.11.2/css/all.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>
    
    <button class="aside-toggle" id="asideToggle" aria-label="Open settings menu">
        <i class="fas fa-bars"></i>
    </button>
    <main>
        <aside>
            <nav>
                <div class="page-name">
                    <a href="../../index.php"><i class="fa-solid fa-arrow-left"></i></a>
                    <h3>Settings</h3>
                </div>
                <ul>
                    <li><a href="#profile" class="active-nav"><i class="fa-solid fa-user"></i> Profile</a></li>
                    <li><a href="#security"><i class="fa-solid fa-lock"></i> Security</a></li>
                    <li><a href="#notifications"><i class="fa-solid fa-bell"></i> Notifications</a></li>
                    <li><a href="#data"><i class="fa-solid fa-database"></i> Data & Privacy</a></li>
                    <li><a href="#help"><i class="fa-solid fa-question-circle"></i> Help</a></li>
                </ul>
            </nav>
        </aside>

        <section class="profile" id="profile">
            <div class="section-header">
                <h3>Profile</h3>
                <p>Manage your personal information</p>
            </div>
            <div class="section-content">
                <?php if (!empty($errors) && ($_POST['section'] ?? '') === 'profile'): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success && ($_POST['section'] ?? '') === 'profile'): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="section" value="profile">
                    <input type="hidden" name="deleteAvatar" value="0">
                    <div class="profile-picture-container">
                        <div class="profile-picture">
                            <?php
                            $avatarPath = $user['avatar'] ?? 'public/img/default-image.jpg';
                            if ($avatarPath !== 'public/img/default-image.jpg' && !file_exists(__DIR__ . '/../../public/' . $avatarPath)) {
                                $avatarPath = 'public/img/default-image.jpg';
                            }
                            ?>
                            <img src="<?php echo htmlspecialchars(BASE_URL . $avatarPath); ?>" alt="Profile Picture">
                        </div>
                        <div class="profile-picture-actions">
                            <button type="button" class="upload-picture" onclick="document.getElementById('avatarInput').click()">Upload picture</button>
                            <input type="file" id="avatarInput" name="avatar" style="display:none;" accept="image/jpeg,image/png,image/gif" onchange="previewAvatar(event)">
                            <?php if ($user['avatar'] && $user['avatar'] !== 'public/img/default-image.jpg'): ?>
                                <button type="button" class="delete" name="deleteAvatar" onclick="this.form.deleteAvatar.value='1'; this.form.submit();"><i class="fa-solid fa-trash"></i></button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="profile-input-container">
                        <div class="input-m">
                            <div class="input-group">
                                <label for="first_name">First name</label>
                                <input type="text" name="first_name" id="first_name" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                            </div>
                            <div class="input-group">
                                <label for="second_name">Second name</label>
                                <input type="text" name="second_name" id="second_name" value="<?php echo htmlspecialchars($user['second_name'] ?? ''); ?>" required>
                            </div>
                        </div>
                        <div class="input-m multi-field" data-field="emails">
                            <label for="email">Emails</label>
                            <?php foreach ($user['emails'] as $index => $email): ?>
                                <div class="input-group multi-row">
                                    <input type="email" name="emails[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($email); ?>" required>
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove(); removeField('../../api/email.php', <?php echo $index; ?>)">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('emails', 'email', '../../api/email.php')">Add email</button>
                        </div>
                        <div class="input-m multi-field" data-field="phones">
                            <label for="phones">Phone numbers</label>
                            <?php foreach ($user['phones'] as $index => $phone): ?>
                                <div class="input-group multi-row">
                                    <input type="tel" name="phones[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($phone); ?>" pattern="[0-9]{10,15}">
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove(); removeField('../../api/phone.php', <?php echo $index; ?>)">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('phones', 'tel', '../../api/phone.php')">Add phone number</button>
                        </div>
                        <div class="input-m multi-field" data-field="addresses">
                            <label>Addresses</label>
                            <?php foreach ($user['addresses'] as $index => $address): ?>
                                <div class="input-group multi-row">
                                    <input type="text" name="addresses[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($address); ?>">
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove(); removeField('../../api/address.php', <?php echo $index; ?>)">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('addresses', 'text', '../../api/address.php')">Add address</button>
                        </div>
                        <div class="input-m multi-field" data-field="country">
                            <label for="country">Country</label>
                            <div class="input-group multi-row">
                                <select name="country" id="country" aria-describedby="country-help">
                                    <option value="">Select a country</option>
                                    <?php foreach (getCountries() as $country): ?>
                                        <option value="<?php echo htmlspecialchars($country['code']); ?>" <?php echo $user['country'] === $country['code'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($country['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <p id="country-help" class="help-text">Select your country of residence. This will be updated when you save your profile.</p>
                            <!-- Verification Modal -->
                            <div id="countryVerificationModal" class="modal" style="display: none;">
                                <div class="modal-content">
                                    <h4>Verify Country Change</h4>
                                    <p>For security purposes, we need to verify this change. A verification code has been sent to your primary email.</p>
                                    <?php if (isset($_SESSION['country_verification_debug'])): ?>
                                        <p style="margin-top:.5rem;color:#7d4cff;font-weight:600;">DEV: verification code — <?php echo htmlspecialchars($_SESSION['country_verification_debug']); ?></p>
                                    <?php endif; ?>
                                    <div class="input-group">
                                        <label for="country_verification">Enter Verification Code</label>
                                        <input type="text" name="country_verification" id="country_verification" 
                                            pattern="[0-9]{6}" maxlength="6" placeholder="Enter 6-digit code">
                                    </div>
                                    <div class="modal-actions">
                                        <button type="button" class="btn-cancel" onclick="cancelCountryChange()">Cancel</button>
                                        <button type="submit" class="btn-verify">Verify & Save</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="save-btn">Save</button>
                        <button type="reset" class="cancel-btn">Cancel</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="security" id="security" style="display:none;">
            <div class="section-header">
                <h3>Security</h3>
                <p>Manage your account security settings</p>
            </div>
            <div class="section-content">
                <?php if (!empty($errors) && ($_POST['section'] ?? '') === 'security'): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success && ($_POST['section'] ?? '') === 'security'): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post">
                    <input type="hidden" name="section" value="security">
                    <div class="input-m multi-field">
                        <label for="current_password">Current Password</label>
                        <div class="input-group">
                            <input type="password" name="current_password" id="current_password" required>
                        </div>
                    </div>
                    <div class="input-m multi-field">
                        <label for="new_password">New Password</label>
                        <div class="input-group">
                            <input type="password" name="new_password" id="new_password">
                        </div>
                    </div>
                    <div class="input-m multi-field">
                        <label for="confirm_password">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" id="confirm_password">
                        </div>
                    </div>
                    <div class="input-m multi-field">
                        <label>Two-Factor Authentication</label>
                        <div class="input-group checkbox-wrapper">
                            <input type="checkbox" name="enable_2fa" id="enable_2fa" <?php echo $user['enable_2fa'] ? 'checked' : ''; ?>>
                            <label for="enable_2fa">Enable 2FA</label>
                        </div>
                        <?php if ($user['enable_2fa'] || (isset($enable2FA) && $enable2FA && empty($errors))): ?>
                            <p>2FA is enabled. Enter code from your authenticator app to verify:</p>
                            <div class="input-group">
                                <input type="text" name="two_fa_code" id="two_fa_code" pattern="[0-9]{6}" placeholder="6-digit code" required>
                            </div>
                            <?php if (isset($otpAuthUrl) && empty($errors)): ?>
                                <p>Scan this QR code with your authenticator app:</p>
                                <div id="qrcode"></div>
                                <p>Or enter this secret manually: <strong><?php echo htmlspecialchars($twoFASecretForDisplay); ?></strong> <button type="button" onclick="navigator.clipboard.writeText('<?php echo addslashes($twoFASecretForDisplay); ?>')">Copy Secret</button></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p>Enable 2FA for added security. A QR code will be provided upon enabling.</p>
                            <p>After enabling, you'll need to enter a verification code from your authenticator app.</p>
                        <?php endif; ?>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="save-btn">Save Changes</button>
                        <button type="reset" class="cancel-btn">Cancel</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="notifications" id="notifications" style="display:none;">
            <div class="section-header">
                <h3>Notifications</h3>
                <p>Customize your notification preferences</p>
            </div>
            <div class="section-content">
                <?php if (!empty($errors) && ($_POST['section'] ?? '') === 'notifications'): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success && ($_POST['section'] ?? '') === 'notifications'): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post">
                    <input type="hidden" name="section" value="notifications">
                    <div class="input-m multi-field">
                        <label>Notification Preferences</label>
                        <div class="input-group checkbox-wrapper">
                            <input type="checkbox" name="notifications[]" value="email" id="notify_email" <?php echo in_array('email', $user['notification_prefs']) ? 'checked' : ''; ?>>
                            <label for="notify_email">Email Notifications</label>
                        </div>
                        <div class="input-group checkbox-wrapper">
                            <input type="checkbox" name="notifications[]" value="push" id="notify_push" <?php echo in_array('push', $user['notification_prefs']) ? 'checked' : ''; ?>>
                            <label for="notify_push">Push Notifications</label>
                        </div>
                        <div class="input-group checkbox-wrapper">
                            <input type="checkbox" name="notifications[]" value="sms" id="notify_sms" <?php echo in_array('sms', $user['notification_prefs']) ? 'checked' : ''; ?>>
                            <label for="notify_sms">SMS Notifications</label>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="save-btn">Save Preferences</button>
                        <button type="reset" class="cancel-btn">Cancel</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="data" id="data" style="display:none;">
            <div class="section-header">
                <h3>Data & Privacy</h3>
                <p>Control your data and privacy options</p>
            </div>
            <div class="section-content">
                <?php if (!empty($errors) && ($_POST['section'] ?? '') === 'data'): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success && ($_POST['section'] ?? '') === 'data'): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post">
                    <input type="hidden" name="section" value="data">
                    <div class="input-m multi-field">
                        <label>Memory Settings</label>
                        <div class="input-group checkbox-wrapper">
                            <input type="checkbox" name="disable_memory" id="disable_memory" <?php echo $user['disable_memory'] ? 'checked' : ''; ?>>
                            <label for="disable_memory">Disable Memory (Conversations will not be saved)</label>
                        </div>
                        <p>To manage specific chats, click the book icon beneath messages and select chats from the menu.</p>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="save-btn">Save Settings</button>
                        <button type="reset" class="cancel-btn">Cancel</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="help" id="help" style="display:none;">
            <div class="section-header">
                <h3>Help</h3>
                <p>Get support and learn more about NewsPulse</p>
            </div>
            <div class="section-content help-section">
                <div class="faq">
                    <h4>Frequently Asked Questions</h4>
                    <div class="faq-item">
                        <div class="faq-question">How do I update my profile?</div>
                        <div class="faq-answer">
                            Go to Settings > Profile, make your changes, and click Save. You can update your name, email, phone number, address, country, and profile picture.
                        </div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question">What is Two-Factor Authentication (2FA)?</div>
                        <div class="faq-answer">
                            2FA adds an extra layer of security to your account. When enabled, you'll need both your password and a code from your authenticator app to log in.
                        </div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question">How can I manage my notification preferences?</div>
                        <div class="faq-answer">
                            Navigate to Settings > Notifications where you can choose to receive notifications via email, push notifications, or SMS.
                        </div>
                    </div>
                    <div class="faq-item">
                        <div class="faq-question">How do I protect my privacy?</div>
                        <div class="faq-answer">
                            Visit Settings > Data & Privacy to control your data settings, including conversation memory and data sharing preferences.
                        </div>
                    </div>
                </div>
                <div class="support-links">
                    <h4>Need More Help?</h4>
                    <a href="https://newspulse.com/support" target="_blank">
                        <i class="fas fa-book"></i>
                        Visit Support Center
                    </a>
                    <a href="mailto:support@newspulse.com">
                        <i class="fas fa-envelope"></i>
                        Email Support Team
                    </a>
                    <a href="https://newspulse.com/chat" target="_blank">
                        <i class="fas fa-comments"></i>
                        Live Chat Support
                    </a>
                    <a href="https://newspulse.com/community" target="_blank">
                        <i class="fas fa-users"></i>
                        Community Forums
                    </a>
                </div>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
        function addField(fieldName, type, apiUrl) {
            const container = document.querySelector(`.multi-field[data-field="${fieldName}"]`);
            if (!container) {
                console.error(`No container found for fieldName: ${fieldName}`);
                return;
            }
            const index = container.getElementsByClassName('multi-row').length;
            const input = document.createElement('div');
            input.className = 'input-group multi-row';
            input.innerHTML = `<input type="${type}" name="${fieldName}[${index}]" ${type === 'email' ? 'required' : ''}> <button type="button" class="remove-field" onclick="this.parentElement.remove(); removeField('${apiUrl}', ${index})">Remove</button>`;
            container.appendChild(input);
            if (apiUrl) {
                fetch(apiUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ userId: <?php echo $userId; ?>, index: index, value: '' })
                }).catch(error => console.error('Error adding field:', error));
            }
        }

        function removeField(apiUrl, index) {
            if (apiUrl) {
                fetch(apiUrl, {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ userId: <?php echo $userId; ?>, index: index })
                }).catch(error => console.error('Error removing field:', error));
            }
        }

        function cancelCountryChange() {
            const countrySelect = document.getElementById('country');
            const verificationModal = document.getElementById('countryVerificationModal');
            
            countrySelect.value = '<?php echo $user['country']; ?>';
            verificationModal.style.display = 'none';
            
            // Clear any pending verification
            fetch('../../api/clear_country_verification.php', {
                method: 'POST',
                credentials: 'same-origin'
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const navLinks = document.querySelectorAll('aside nav ul li a');
            const sections = document.querySelectorAll('main section');

            navLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    navLinks.forEach(l => l.classList.remove('active-nav'));
                    this.classList.add('active-nav');
                    sections.forEach(section => section.style.display = 'none');
                    document.querySelector(this.getAttribute('href')).style.display = 'block';
                });
            });

            const aside = document.querySelector('aside');
            const toggle = document.getElementById('asideToggle');
            const overlay = document.createElement('div');
            overlay.className = 'aside-overlay';
            document.body.appendChild(overlay);

            toggle?.addEventListener('click', () => {
                aside.classList.toggle('open');
                overlay.classList.toggle('show');
            });

            overlay.addEventListener('click', () => {
                aside.classList.remove('open');
                overlay.classList.remove('show');
            });

            // Close on nav link click
            document.querySelectorAll('aside nav ul li a').forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 900) {
                        aside.classList.remove('open');
                        overlay.classList.remove('show');
                    }
                });
            });

            // Preview avatar before upload
            window.previewAvatar = function(event) {
                const file = event.target.files[0];
                const preview = document.querySelector('.profile-picture img');
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                }
            };

            // Render QR code if available
            <?php if (isset($otpAuthUrl) && empty($errors)): ?>
                const qrCodeContainer = document.getElementById('qrcode');
                if (qrCodeContainer) {
                    new QRCode(qrCodeContainer, {
                        text: '<?php echo addslashes($otpAuthUrl); ?>',
                        width: 128,
                        height: 128
                    });
                }
            <?php endif; ?>

            // FAQ Accordion
            const faqItems = document.querySelectorAll('.faq-item');
            faqItems.forEach(item => {
                const question = item.querySelector('.faq-question');
                question.addEventListener('click', () => {
                    const isActive = item.classList.contains('active');
                    faqItems.forEach(faq => faq.classList.remove('active'));
                    if (!isActive) {
                        item.classList.add('active');
                    }
                });
            });

            const countrySelect = document.getElementById('country');
            const verificationModal = document.getElementById('countryVerificationModal');
            const originalCountry = '<?php echo $user['country']; ?>';
            
            countrySelect.addEventListener('change', function() {
                if (this.value !== originalCountry) {
                    // Show verification modal when country changes
                    verificationModal.style.display = 'flex';
                    
                    // Submit form to trigger verification code generation
                    this.form.submit();
                }
            });
            
            // Show modal if verification is required
            <?php if (in_array('country_verification_required', $errors ?? [])): ?>
                verificationModal.style.display = 'flex';
            <?php endif; ?>
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>