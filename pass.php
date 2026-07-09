<?php
$password = '';
$hash = '';
$algorithm = 'bcrypt';
$error = '';

$algorithms = [
    'bcrypt' => 'BCrypt (Recommended)',
    'argon2i' => 'Argon2i',
    'argon2id' => 'Argon2ID (Most Secure)',
    'sha256' => 'SHA-256',
    'md5' => 'MD5 (Not Recommended)'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $algorithm = $_POST['algorithm'] ?? 'bcrypt';
    
    if (empty($password)) {
        $error = 'Please enter a password to hash.';
    } else {
        try {
            switch ($algorithm) {
                case 'bcrypt':
                    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                    break;
                case 'argon2i':
                    $hash = password_hash($password, PASSWORD_ARGON2I);
                    break;
                case 'argon2id':
                    $hash = password_hash($password, PASSWORD_ARGON2ID);
                    break;
                case 'sha256':
                    $hash = hash('sha256', $password);
                    break;
                case 'md5':
                    $hash = md5($password);
                    break;
                default:
                    $hash = password_hash($password, PASSWORD_DEFAULT);
            }
        } catch (Exception $e) {
            $error = 'Error generating hash: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Hash Maker</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 600px;
            padding: 30px;
        }
        
        h1 {
            color: #333;
            margin-bottom: 10px;
            text-align: center;
        }
        
        .subtitle {
            color: #666;
            text-align: center;
            margin-bottom: 30px;
            font-size: 0.95em;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #444;
        }
        
        input, select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #6a11cb;
        }
        
        .btn {
            background: linear-gradient(to right, #6a11cb, #2575fc);
            color: white;
            border: none;
            padding: 14px 20px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(106, 17, 203, 0.3);
        }
        
        .result-container {
            margin-top: 30px;
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            border-left: 4px solid #6a11cb;
        }
        
        .result-label {
            font-weight: 600;
            color: #555;
            margin-bottom: 10px;
        }
        
        .hash-output {
            background: #e9ecef;
            padding: 15px;
            border-radius: 6px;
            word-break: break-all;
            font-family: monospace;
            font-size: 14px;
            color: #333;
        }
        
        .error {
            background: #ffe6e6;
            color: #c00;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c00;
        }
        
        .info-box {
            background: #e6f7ff;
            padding: 15px;
            border-radius: 8px;
            margin-top: 25px;
            border-left: 4px solid #2575fc;
        }
        
        .info-title {
            font-weight: 600;
            color: #2575fc;
            margin-bottom: 8px;
        }
        
        .algorithm-info {
            font-size: 0.85em;
            color: #666;
            line-height: 1.5;
        }
        
        footer {
            text-align: center;
            margin-top: 20px;
            color: #888;
            font-size: 0.85em;
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 20px;
            }
            
            h1 {
                font-size: 1.5em;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 Password Hash Maker</h1>
        <p class="subtitle">Securely hash passwords for storage in databases</p>
        
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="password">Password to Hash:</label>
                <input type="text" id="password" name="password" value="<?php echo htmlspecialchars($password); ?>" placeholder="Enter password to hash" required>
            </div>
            
            <div class="form-group">
                <label for="algorithm">Hashing Algorithm:</label>
                <select id="algorithm" name="algorithm">
                    <?php foreach ($algorithms as $key => $name): ?>
                        <option value="<?php echo $key; ?>" <?php echo $algorithm === $key ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <button type="submit" class="btn">Generate Secure Hash</button>
        </form>
        
        <?php if ($hash): ?>
            <div class="result-container">
                <div class="result-label">Generated Hash:</div>
                <div class="hash-output"><?php echo htmlspecialchars($hash); ?></div>
            </div>
        <?php endif; ?>
        
        <div class="info-box">
            <div class="info-title">About Password Hashing</div>
            <div class="algorithm-info">
                <p><strong>BCrypt</strong>: Recommended for most applications. Automatically includes salt.</p>
                <p><strong>Argon2ID</strong>: Most secure option, winner of Password Hashing Competition.</p>
                <p><strong>SHA-256</strong>: Cryptographic hash, but not designed for passwords specifically.</p>
                <p><strong>MD5</strong>: Weak and vulnerable, not recommended for password storage.</p>
            </div>
        </div>
        
        <footer>
            <p>Always store hashed passwords, never plain text. Verify with password_verify() for bcrypt/argon2.</p>
        </footer>
    </div>
</body>
</html>