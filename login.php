<?php
declare(strict_types=1);

/* ----------------------------------------------------------------------------
   BOOTSTRAP & CONFIGURATION
   ------------------------------------------------------------------------- */
ob_start(); 
session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';

$pdo = get_pdo();
if (!$pdo) {
    die('System Error: Database connection failed.');
}

/* ----------------------------------------------------------------------------
   1. AUTO-SETUP: CREATE OTP TABLE
   ------------------------------------------------------------------------- */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS admin_otps (
        id INT AUTO_INCREMENT PRIMARY KEY,
        phone VARCHAR(20) NOT NULL,
        otp_hash VARCHAR(255) NOT NULL,
        used TINYINT(1) DEFAULT 0,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(phone),
        INDEX(expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* ----------------------------------------------------------------------------
   2. FETCH SETTINGS & CREDENTIALS
   ------------------------------------------------------------------------- */
$stmt = $pdo->query("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('ADMIN_USERNAME', 'ADMIN_PASSWORD')");
$creds = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$REAL_USER = $creds['ADMIN_USERNAME'] ?? 'admin';
$REAL_PASS = $creds['ADMIN_PASSWORD'] ?? 'admin123';

// State Variables
$error   = '';
$success = '';
$debug   = '';
$mode    = $_POST['mode'] ?? 'password';

/* ----------------------------------------------------------------------------
   3. HELPER: SEND WHATSAPP MESSAGE
   ------------------------------------------------------------------------- */
function sendWhatsappOTP(string $phone, string $otp): bool
{
    global $debug;

    $instanceId  = defined('WAWP_INSTANCE_ID') ? WAWP_INSTANCE_ID : '';
    $accessToken = defined('WAWP_ACCESS_TOKEN') ? WAWP_ACCESS_TOKEN : '';

    if (empty($instanceId) || empty($accessToken)) {
        $debug = 'WhatsApp credentials missing in Settings.';
        return false;
    }

    if (strlen($phone) === 10) {
        $phone = '91' . $phone;
    }

    $message = "🔐 *Farsanwala Admin Login*\n\nYour OTP is *$otp*\nValid for 5 minutes.";
    
    $url = "https://wawp.net/wp-json/awp/v1/send";
    $query = http_build_query([
        'instance_id'  => $instanceId,
        'access_token' => $accessToken,
        'chatId'       => $phone,
        'message'      => $message
    ]);

    $ch = curl_init($url . '?' . $query);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_POSTFIELDS     => '' 
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        $debug = "Connection Error: " . $curlErr;
        return false;
    }

    return ($httpCode >= 200 && $httpCode < 300);
}

/* ----------------------------------------------------------------------------
   4. HANDLE REQUEST
   ------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // === A. PASSWORD LOGIN ===
    if ($mode === 'password') {
        $u = trim($_POST['username'] ?? '');
        $p = trim($_POST['password'] ?? '');

        // --- 🔥 GUEST LOGIN CHECK (Fixed) ---
        // Case-insensitive check for username (guest/Guest/GUEST)
        if (strcasecmp($u, 'Guest') === 0 && $p === 'Guest987654') {
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id'] = 0; // Dummy ID for guest
            $_SESSION['role'] = 'guest'; 
            $_SESSION['admin_role'] = 'GUEST'; 
            session_write_close();
            header('Location: dashboard.php');
            exit;
        }
        // ----------------------------

        if ($u === $REAL_USER && $p === $REAL_PASS) {
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id'] = 1; // Real Admin ID
            $_SESSION['role'] = 'admin'; 
            $_SESSION['admin_role'] = 'PASSWORD';
            session_write_close();
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid username or password';
        }
    }

    // === B. OTP LOGIN ===
    if ($mode === 'otp') {
        $rawPhone = trim($_POST['phone'] ?? '');
        $phone    = preg_replace('/\D/', '', $rawPhone);

        // 1. Validate & Whitelist
        if (strlen($phone) < 10) {
            $error = 'Enter a valid 10-digit mobile number';
        } elseif (!in_array($phone, ['9898654707', '8000793212'])) {
            $error = 'Access Denied: Number not authorized.';
        }
        
        // 2. Verify OTP
        elseif (isset($_POST['otp_code'])) {
            $code = trim($_POST['otp_code']);
            
            $stmt = $pdo->prepare("SELECT * FROM admin_otps WHERE phone = ? AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1");
            $stmt->execute([$phone]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && password_verify($code, $row['otp_hash'])) {
                $pdo->prepare("UPDATE admin_otps SET used = 1 WHERE id = ?")->execute([$row['id']]);
                
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id'] = 1; // Real Admin
                $_SESSION['role'] = 'admin'; 
                $_SESSION['admin_role'] = 'OTP';
                session_write_close();
                header('Location: dashboard.php');
                exit;
            } else {
                $error   = 'Invalid or expired OTP code';
                $success = 'enter_code'; 
            }
        } 
        
        // 3. Send OTP
        else {
            $otp  = (string) random_int(100000, 999999);
            $hash = password_hash($otp, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("INSERT INTO admin_otps (phone, otp_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))");
            $stmt->execute([$phone, $hash]);

            if (sendWhatsappOTP($phone, $otp)) {
                $success = 'enter_code';
            } else {
                $error = 'Failed to send WhatsApp message. ' . htmlspecialchars($debug);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: '#f97316', secondary: '#fbbf24' },
                    fontFamily: { sans: ['Inter', 'sans-serif'], serif: ['Pacifico', 'cursive'] },
                    animation: {
                        'float': 'float 8s ease-in-out infinite',
                        'float-delayed': 'float 8s ease-in-out 4s infinite',
                    },
                    keyframes: {
                        float: { '0%, 100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-20px)' } }
                    }
                }
            }
        }
    </script>
    <style>
        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(80px); z-index: 0; opacity: 0.6; }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.1);
        }
        
        .tab-btn { transition: all 0.3s ease; }
        .tab-btn.active {
            background: white;
            color: #f97316;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .tab-btn.inactive {
            color: #6b7280;
            background: transparent;
        }
        .hidden { display: none; }
    </style>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen font-sans relative overflow-hidden">

    <div class="absolute inset-0 bg-grid-pattern pointer-events-none z-0"></div>
    <div class="blob bg-orange-200 w-96 h-96 rounded-full top-0 left-64 animate-float"></div>
    <div class="blob bg-yellow-200 w-[500px] h-[500px] rounded-full bottom-0 right-0 animate-float-delayed"></div>

    <div class="relative z-10 w-full max-w-md p-6">
        <div class="glass-card rounded-3xl overflow-hidden shadow-2xl">
            
            <div class="text-center pt-10 pb-6 px-8">
                <h1 class="text-4xl text-primary font-serif mb-2 drop-shadow-sm">Farsanwala</h1>
                <p class="text-xs text-gray-500 font-bold uppercase tracking-[0.2em]">Admin Access Panel</p>
            </div>

            <div class="px-8 pb-10">
                
                <div class="flex bg-gray-100/80 p-1.5 rounded-xl mb-8">
                    <button type="button" onclick="setMode('password')" id="tab-pass" class="tab-btn flex-1 py-2.5 text-sm rounded-lg">Password</button>
                    <button type="button" onclick="setMode('otp')" id="tab-otp" class="tab-btn flex-1 py-2.5 text-sm rounded-lg">Mobile OTP</button>
                </div>

                <?php if ($error): ?>
                    <div class="mb-6 bg-red-50 border border-red-100 text-red-600 px-4 py-3 rounded-xl text-sm flex items-start gap-3 shadow-sm">
                        <i class="ri-error-warning-fill text-lg mt-0.5"></i>
                        <span class="font-medium"><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success === 'enter_code'): ?>
                    <div class="mb-6 bg-green-50 border border-green-100 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-3 shadow-sm">
                        <div class="w-8 h-8 bg-green-100 rounded-full flex items-center justify-center text-green-600">
                            <i class="ri-whatsapp-fill"></i>
                        </div>
                        <span class="font-medium">OTP sent to WhatsApp!</span>
                    </div>
                <?php endif; ?>

                <form method="post" autocomplete="off">
                    <input type="hidden" name="mode" id="input-mode" value="<?= htmlspecialchars($mode) ?>">

                    <div id="form-password" class="hidden space-y-5">
                        <div class="space-y-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Username</label>
                            <div class="relative">
                                <i class="ri-user-line absolute left-4 top-3.5 text-gray-400"></i>
                                <input type="text" name="username" class="w-full bg-gray-50 border border-gray-200 rounded-xl py-3 pl-11 pr-4 text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-primary/20 focus:border-primary focus:bg-white outline-none transition-all" placeholder="admin">
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-xs font-bold text-gray-500 uppercase ml-1">Password</label>
                            <div class="relative">
                                <i class="ri-lock-line absolute left-4 top-3.5 text-gray-400"></i>
                                <input type="password" name="password" class="w-full bg-gray-50 border border-gray-200 rounded-xl py-3 pl-11 pr-4 text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-primary/20 focus:border-primary focus:bg-white outline-none transition-all" placeholder="•••••••">
                            </div>
                        </div>
                        <button class="w-full bg-gradient-to-r from-primary to-orange-600 hover:from-orange-600 hover:to-orange-700 text-white font-bold py-3.5 rounded-xl shadow-lg shadow-orange-200 transition-all transform hover:-translate-y-0.5 active:translate-y-0 mt-2">
                            Sign In Securely
                        </button>
                    </div>

                    <div id="form-otp" class="hidden space-y-6">
                        <?php if ($success !== 'enter_code'): ?>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-gray-500 uppercase ml-1">Mobile Number</label>
                                <div class="relative">
                                    <i class="ri-smartphone-line absolute left-4 top-3.5 text-gray-400"></i>
                                    <input type="text" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl py-3 pl-11 pr-4 text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-primary/20 focus:border-primary focus:bg-white outline-none transition-all font-mono" placeholder="9898654707">
                                </div>
                                <p class="text-[10px] text-gray-400 ml-1">Only authorized numbers allowed.</p>
                            </div>
                            <button class="w-full bg-gray-900 hover:bg-black text-white font-bold py-3.5 rounded-xl shadow-lg transition-all transform hover:-translate-y-0.5 active:translate-y-0 flex items-center justify-center gap-2">
                                <span>Send OTP</span> <i class="ri-send-plane-fill"></i>
                            </button>
                        <?php else: ?>
                            <input type="hidden" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
                            <div class="space-y-1 text-center">
                                <label class="text-xs font-bold text-gray-500 uppercase">Enter Verification Code</label>
                                <input type="text" name="otp_code" class="w-full bg-white border border-gray-200 rounded-xl py-3 px-4 text-center text-2xl tracking-[0.5em] font-mono font-bold text-gray-800 focus:ring-2 focus:ring-green-500/30 focus:border-green-500 outline-none transition-all" placeholder="000000" autofocus maxlength="6">
                            </div>
                            <button class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-3.5 rounded-xl shadow-lg shadow-green-100 transition-all transform hover:-translate-y-0.5 active:translate-y-0 flex items-center justify-center gap-2">
                                <i class="ri-shield-check-fill"></i> Verify & Login
                            </button>
                        <?php endif; ?>
                    </div>

                </form>
            </div>
        </div>
        
        <div class="text-center mt-6 text-xs text-gray-400 font-medium">
            &copy; <?= date('Y') ?> Farsanwala By Alay(9AppleWeb). Secure Admin Portal.
        </div>
    </div>

<script>
function setMode(mode) {
    document.getElementById('input-mode').value = mode;
    
    const passForm = document.getElementById('form-password');
    const otpForm  = document.getElementById('form-otp');
    const tabPass  = document.getElementById('tab-pass');
    const tabOtp   = document.getElementById('tab-otp');

    if (mode === 'password') {
        passForm.classList.remove('hidden');
        otpForm.classList.add('hidden');
        
        tabPass.classList.add('active');
        tabPass.classList.remove('inactive');
        
        tabOtp.classList.add('inactive');
        tabOtp.classList.remove('active');
    } else {
        passForm.classList.add('hidden');
        otpForm.classList.remove('hidden');
        
        tabOtp.classList.add('active');
        tabOtp.classList.remove('inactive');
        
        tabPass.classList.add('inactive');
        tabPass.classList.remove('active');
    }
}

// Restore state on reload
setMode('<?= htmlspecialchars($mode) ?>');
</script>

</body>
</html>