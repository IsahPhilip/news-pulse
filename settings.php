<?php
session_start();
include __DIR__ . '/../../config/db_connect.php';


require_once __DIR__ . '/../../vendor/autoload.php'; // For Spomky-Labs/otphp
use OTPHP\TOTP;
use OTPHP\Factory;

// Compatibility shim to resolve "Undefined type 'Otp\Otp'"
// Some analyzers or integrations may reference the Otp\Otp type.
// Create a runtime alias to OTPHP\TOTP if available, otherwise define a minimal stub.
if (!class_exists('Otp\\Otp')) {
    if (class_exists('OTPHP\\TOTP')) {
        class_alias('OTPHP\\TOTP', 'Otp\\Otp');
    } else {
        eval('namespace Otp { class Otp {} }');
    }
}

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
$user['emails'] = json_decode($user['email'], true) ?: [$user['email']];
$user['phones'] = json_decode($user['phone'], true) ?: [];
$user['addresses'] = json_decode($user['address'], true) ?: [];
$user['notification_prefs'] = json_decode($user['notification_prefs'], true) ?: [];

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $second_name = trim($_POST['second_name'] ?? '');
    $emails = array_filter(array_map('trim', $_POST['emails'] ?? []));
    $phones = array_filter(array_map('trim', $_POST['phones'] ?? []));
    $addresses = array_filter(array_map('trim', $_POST['addresses'] ?? []));
    $country = $_POST['country'] ?? '';
    $avatar = $_FILES['avatar'] ?? null;
    $deleteAvatar = isset($_POST['deleteAvatar']) ? true : false;
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $enable2FA = isset($_POST['enable_2fa']) ? 1 : 0;
    $twoFACode = $_POST['two_fa_code'] ?? '';
    $notificationPrefs = $_POST['notifications'] ?? [];
    $disableMemory = isset($_POST['disable_memory']) ? 1 : 0;

    // Validation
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
    if ($country && !in_array($country, array_column(getCountries(), 'code'))) $errors[] = "Invalid country selected.";

    if ($avatar && $avatar['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($avatar['error'] !== UPLOAD_ERR_OK) $errors[] = "Error uploading avatar.";
        elseif ($avatar['size'] > 5 * 1024 * 1024) $errors[] = "Avatar size must not exceed 5MB.";
        elseif (!in_array($avatar['type'], ['image/jpeg', 'image/png', 'image/gif'])) $errors[] = "Only JPEG, PNG, and GIF images are allowed.";
    }

    if ($_POST['section'] === 'security') {
        if (!password_verify($currentPassword, $user['passwordHash'])) $errors[] = "Current password is incorrect.";
        if (!empty($newPassword) || !empty($confirmPassword)) {
            if (strlen($newPassword) < 8) $errors[] = "New password must be at least 8 characters.";
            if ($newPassword !== $confirmPassword) $errors[] = "Passwords do not match.";
        }
        if ($enable2FA && $user['enable_2fa'] == 0) {
            // generate a secret to verify the provided code and keep it to save later
            $newTwoFASecret = TOTP::create()->getSecret();
            $totpForVerify = TOTP::create($newTwoFASecret);
            if (!$twoFACode || !$totpForVerify->verify($twoFACode)) $errors[] = "Invalid 2FA code.";
        } elseif (!$enable2FA && $user['enable_2fa'] == 1) {
            // Disable 2FA (no code required for disable)
            $newTwoFASecret = null;
        }
    }

    if (empty($errors)) {
        $avatarPath = $user['avatar'];
        if ($deleteAvatar && $user['avatar'] && $user['avatar'] !== '/public/img/default-image.jpg') {
            if (file_exists(__DIR__ . '/../../public' . $user['avatar'])) unlink(__DIR__ . '/../../public' . $user['avatar']);
            $avatarPath = '/public/img/default-image.jpg';
        } elseif ($avatar && $avatar['error'] === UPLOAD_ERR_OK) {
            $avatarName = uniqid() . '_' . basename($avatar['name']);
            $targetDir = __DIR__ . '/../../public/uploads/';
            $targetFile = $targetDir . $avatarName;
            if (move_uploaded_file($avatar['tmp_name'], $targetFile)) {
                $avatarPath = '/public/uploads/' . $avatarName;
                if ($user['avatar'] && $user['avatar'] !== '/public/img/default-image.jpg' && file_exists(__DIR__ . '/../../public' . $user['avatar'])) {
                    unlink(__DIR__ . '/../../public' . $user['avatar']);
                }
            } else $errors[] = "Failed to upload avatar.";
        }

        $emailJson = json_encode($emails);
        $phoneJson = json_encode($phones);
        $addressJson = json_encode($addresses);
        $notificationPrefsJson = json_encode($notificationPrefs);

        if (empty($errors)) {
            $stmt = $conn->prepare("UPDATE users SET first_name = ?, second_name = ?, email = ?, phone = ?, address = ?, country = ?, avatar = ?, enable_2fa = ?, two_fa_secret = ?, notification_prefs = ?, disable_memory = ? WHERE userId = ?");
            // use the generated secret from validation if present, otherwise fall back to existing or create a new secret
            $twoFASecret = $enable2FA ? ($user['two_fa_secret'] ?? ($newTwoFASecret ?? TOTP::create()->getSecret())) : null;
            $stmt->bind_param('sssssssisssi', $first_name, $second_name, $emailJson, $phoneJson, $addressJson, $country, $avatarPath, $enable2FA, $twoFASecret, $notificationPrefsJson, $disableMemory, $userId);

            if ($stmt->execute()) {
                if ($_POST['section'] === 'security' && !empty($newPassword)) {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updatePassStmt = $conn->prepare("UPDATE users SET passwordHash = ? WHERE userId = ?");
                    $updatePassStmt->bind_param('si', $hashedPassword, $userId);
                    $updatePassStmt->execute();
                    $updatePassStmt->close();
                }
                $_SESSION['user'] = array_merge($_SESSION['user'], ['first_name' => $first_name, 'second_name' => $second_name, 'email' => $emailJson, 'avatar' => $avatarPath, 'enable_2fa' => $enable2FA, 'two_fa_secret' => $twoFASecret]);
                if ($enable2FA && !$user['enable_2fa']) {
                    // Display QR code for new 2FA setup
                    $totpForQr = TOTP::create($twoFASecret);
                    // set label to user's email and obtain provisioning URI for QR/OTP apps
                    $totpForQr->setLabel($_SESSION['user']['email']);
                    $otpAuthUrl = $totpForQr->getProvisioningUri();
                    echo "<script>alert('Scan this QR code with your authenticator app: $otpAuthUrl');</script>";
                }
                }
            } else $errors[] = "Failed to update settings.";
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
</head>
<body>
    <?php include __DIR__ . '/../components/header.php'; ?>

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
                <p>Real-time information and activities of your property</p>
            </div>
            <div class="section-content">
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="section" value="profile">
                    <input type="hidden" name="deleteAvatar" value="0">
                    <div class="profile-picture-container">
                        <div class="profile-picture">
                            <img src="<?php echo htmlspecialchars($user['avatar'] ?? 'public/img/default-image.jpg'); ?>" alt="Profile Picture">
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
                        <div class="input-m multi-field">
                            <label for="email">Emails</label>
                            <?php foreach ($user['emails'] as $index => $email): ?>
                                <div class="input-group multi-row">
                                    <input type="email" name="emails[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($email); ?>" required>
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove()">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('emails', 'email', '../../api/email.php')">Add email</button>
                        </div>
                        <div class="input-m multi-field">
                            <label for="phones">Phone numbers</label>
                            <?php foreach ($user['phones'] as $index => $phone): ?>
                                <div class="input-group multi-row">
                                    <input type="tel" name="phones[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($phone); ?>" pattern="[0-9]{10,15}">
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove()">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('phones', 'tel', '../../api/phone.php')">Add phone number</button>
                        </div>
                        <div class="input-m multi-field">
                            <label>Addresses</label>
                            <?php foreach ($user['addresses'] as $index => $address): ?>
                                <div class="input-group multi-row">
                                    <input type="text" name="addresses[<?php echo $index; ?>]" value="<?php echo htmlspecialchars($address); ?>">
                                    <button type="button" class="remove-field" onclick="this.parentElement.remove()">Remove</button>
                                </div>
                            <?php endforeach; ?>
                            <button type="button" class="add-btn" onclick="addField('addresses', 'text', '../../api/address.php')">Add address</button>
                        </div>
                        <div class="input-m multi-field">
                            <label for="country">Country</label>
                            <div class="input-group multi-row">
                                <select name="country" id="country">
                                    <option value="">Select a country</option>
                                    <?php foreach (getCountries() as $country): ?>
                                        <option value="<?php echo htmlspecialchars($country['code']); ?>" <?php echo $user['country'] === $country['code'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($country['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" onclick="alert('Country change feature coming soon!')">Change country</button>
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
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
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
                        <div class="input-group">
                            <input type="checkbox" name="enable_2fa" id="enable_2fa" <?php echo $user['enable_2fa'] ? 'checked' : ''; ?>>
                            <label for="enable_2fa">Enable 2FA</label>
                        </div>
                        <?php if ($user['enable_2fa']): ?>
                            <p>2FA is enabled. Enter code from your authenticator app:</p>
                            <div class="input-group">
                                <input type="text" name="two_fa_code" id="two_fa_code" pattern="[0-9]{6}" placeholder="6-digit code" required>
                            </div>
                        <?php else: ?>
                            <p>Enable 2FA for added security. A QR code will be provided upon enabling.</p>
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
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post">
                    <input type="hidden" name="section" value="notifications">
                    <div class="input-m">
                        <label>Notification Preferences</label>
                        <div class="input-group">
                            <input type="checkbox" name="notifications[]" value="email" id="notify_email" <?php echo in_array('email', $user['notification_prefs']) ? 'checked' : ''; ?>>
                            <label for="notify_email">Email Notifications</label>
                        </div>
                        <div class="input-group">
                            <input type="checkbox" name="notifications[]" value="push" id="notify_push" <?php echo in_array('push', $user['notification_prefs']) ? 'checked' : ''; ?>>
                            <label for="notify_push">Push Notifications</label>
                        </div>
                        <div class="input-group">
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
                <?php if (!empty($errors)): ?>
                    <div class="error-messages">
                        <?php foreach ($errors as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="success-message">
                        <p><?php echo htmlspecialchars($success); ?></p>
                    </div>
                <?php endif; ?>
                <form action="" method="post">
                    <input type="hidden" name="section" value="data">
                    <div class="input-m">
                        <label>Memory Settings</label>
                        <div class="input-group">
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
            <div class="section-content">
                <div class="faq">
                    <h4>Frequently Asked Questions</h4>
                    <ul>
                        <li><strong>How do I update my profile?</strong> <p>Go to Settings > Profile, edit your details, and click Save.</p></li>
                        <li><strong>What is 2FA?</strong> <p>Two-Factor Authentication adds an extra layer of security using a code from your authenticator app.</p></li>
                        <li><strong>How do I contact support?</strong> <p>Email us at support@newspulse.com or visit our <a href="https://newspulse.com/support" target="_blank">support page</a>.</p></li>
                    </ul>
                </div>
                <div class="support-links">
                    <a href="https://newspulse.com/support" target="_blank">Visit Support Page</a>
                    <a href="mailto:support@newspulse.com">Email Support</a>
                </div>
            </div>
        </section>
    </main>

    <?php include __DIR__ . '/../components/footer.php'; ?>

    <script src="../js/main.js"></script>
    <script>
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

            function previewAvatar(event) {
                const file = event.target.files[0];
                const preview = document.querySelector('.profile-picture img');
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                }
            }

            function addField(fieldName, type, apiUrl) {
                const container = document.querySelector(`.multi-field[label="${fieldName}"]`);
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
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>