<?php
session_start();

if(isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true){
    header("location: dashboard/index.php");
    exit;
}

require_once "config/db.php";

$matricule = $password = "";
$matricule_err = $password_err = $login_err = "";

if($_SERVER["REQUEST_METHOD"] == "POST"){
    $matricule = trim($_POST["matricule"]);
    $mot_de_passe = trim($_POST["password"]);
    
    $errors = [];
    
    if(empty($matricule)) {
        $errors[] = "Veuillez entrer votre matricule.";
    }
    
    if(empty($mot_de_passe)) {
        $errors[] = "Veuillez entrer votre mot de passe.";
    }
    
    if(empty($errors)) {
        $sql = "SELECT id, prenom, nom, matricule, grade, role, mot_de_passe, status FROM agents WHERE matricule = ?";
        
        if($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("s", $matricule);
            
            if($stmt->execute()) {
                $stmt->store_result();
                
                if($stmt->num_rows == 1) {
                    $stmt->bind_result($id, $prenom, $nom, $matricule, $grade, $role, $hashed_password, $status);
                    if($stmt->fetch()) {
                        if($status == 0) {
                            $account_disabled = true;
                            $errors[] = "Ce compte a été désactivé. Veuillez contacter un administrateur.";
                        }
                        elseif(password_verify($mot_de_passe, $hashed_password)) {
                            session_start();
                            
                            $_SESSION["loggedin"] = true;
                            $_SESSION["id"] = $id;
                            $_SESSION["matricule"] = $matricule;
                            $_SESSION["prenom"] = $prenom;
                            $_SESSION["nom"] = $nom;
                            $_SESSION["grade"] = $grade;
                            $_SESSION["role"] = $role;
                            
                            $description = "Connexion au système MDT";
                            $ip = $_SERVER['REMOTE_ADDR'];
                            
                            $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
                            if($log_stmt = $mysqli->prepare($log_sql)) {
                                $action = "Connexion";
                                $log_stmt->bind_param("isss", $id, $action, $description, $ip);
                                $log_stmt->execute();
                                $log_stmt->close();
                            }
                            
                            header("location: dashboard/index.php");
                            exit;
                        } else {
                            $errors[] = "Le matricule ou le mot de passe est incorrect.";
                        }
                    }
                } else {
                    $errors[] = "Le matricule ou le mot de passe est incorrect.";
                }
            } else {
                $errors[] = "Une erreur est survenue. Veuillez réessayer plus tard.";
            }

            $stmt->close();
        }
    }
    
    $mysqli->close();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MDT - Connexion</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-image: linear-gradient(to bottom right, #1f2937, #111827);
            background-attachment: fixed;
        }
        .loading:after {
            content: '';
            position: absolute;
            width: 20px;
            height: 20px;
            top: 50%;
            left: 50%;
            margin-top: -10px;
            margin-left: -10px;
            border-radius: 50%;
            border: 2px solid #374151;
            border-top-color: #60a5fa;
            animation: spinner .6s linear infinite;
        }

        @keyframes spinner {
            to {transform: rotate(360deg);}
        }

        input:focus, textarea:focus, select:focus {
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.5);
        }
        
        .login-card {
            backdrop-filter: blur(10px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px -12px rgba(0, 0, 0, 0.7);
        }
        
        .input-field {
            transition: border-color 0.2s ease;
        }
        
        .input-field:focus {
            border-color: #3b82f6;
        }
        
        .btn-login {
            position: relative;
            overflow: hidden;
        }
        
        .btn-login:before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: 0.5s;
        }
        
        .btn-login:hover:before {
            left: 100%;
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 16px;
            border-radius: 8px;
            background-color: rgba(17, 24, 39, 0.95);
            border-left: 4px solid #3b82f6;
            color: #fff;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            transform: translateX(calc(100% + 40px));
            transition: transform 0.3s ease-out;
            z-index: 50;
            max-width: 350px;
        }
        
        .notification.show {
            transform: translateX(0);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-gray-800 bg-opacity-80 rounded-xl shadow-2xl overflow-hidden login-card">
        <div class="bg-gray-700 bg-opacity-70 py-6 px-4 border-b border-gray-600">
            <div class="text-center">
                <img src="assets/roxwood_police.png" alt="Logo Sheriff" class="h-28 mx-auto mb-2 drop-shadow-lg">
                <h2 class="mt-2 text-3xl font-bold text-white tracking-tight">Système MDT</h2>
                <p class="text-gray-300 mt-1">Bureau du Shérif</p>
            </div>
        </div>
        
        <div class="p-8">
            <h3 class="text-xl font-semibold text-gray-100 mb-6 text-center">Connexion</h3>
            
            <?php 
            if(!empty($login_err)){
                echo '<div class="bg-red-900 bg-opacity-70 border-l-4 border-red-500 text-red-100 p-4 mb-6 rounded-r" role="alert">';
                echo '<p class="font-bold">Erreur</p>';
                echo '<p>' . $login_err . '</p>';
                echo '</div>';
            }        
            ?>

            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                <div class="mb-5">
                    <label for="matricule" class="block text-gray-300 text-sm font-medium mb-2">Matricule</label>
                    <input type="text" name="matricule" id="matricule" class="bg-gray-700 bg-opacity-50 shadow appearance-none border border-gray-600 rounded-lg w-full py-3 px-4 text-gray-100 leading-tight focus:outline-none focus:border-blue-500 input-field <?php echo (!empty($matricule_err)) ? 'border-red-500' : ''; ?>" value="<?php echo $matricule; ?>">
                    <span class="text-red-400 text-xs mt-1 block"><?php echo $matricule_err; ?></span>
                </div>    
                
                <div class="mb-6">
                    <label for="password" class="block text-gray-300 text-sm font-medium mb-2">Mot de passe</label>
                    <input type="password" name="password" id="password" class="bg-gray-700 bg-opacity-50 shadow appearance-none border border-gray-600 rounded-lg w-full py-3 px-4 text-gray-100 leading-tight focus:outline-none focus:border-blue-500 input-field <?php echo (!empty($password_err)) ? 'border-red-500' : ''; ?>">
                    <span class="text-red-400 text-xs mt-1 block"><?php echo $password_err; ?></span>
                </div>
                
                <div class="flex items-center justify-between">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2.5 px-5 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition duration-300 ease-in-out btn-login">
                        Connexion
                    </button>
                    <a href="#" id="forgot-password" class="inline-block align-baseline font-medium text-sm text-blue-400 hover:text-blue-300 transition duration-300">
                        Mot de passe oublié?
                    </a>
                </div>
            </form>
        </div>
        
        <div class="bg-gray-900 bg-opacity-80 py-4 px-6 text-center text-xs text-gray-500 border-t border-gray-800">
            &copy; <?php echo date("Y"); ?> Pourcentage RP & Laugh - Tous droits réservés
        </div>
    </div>
    
    <div id="notification" class="notification">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <svg class="h-5 w-5 text-blue-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2h-1V9z" clip-rule="evenodd" />
                </svg>
            </div>
            <div class="ml-3">
                <p class="text-sm font-medium text-gray-100">Information</p>
                <p class="mt-1 text-sm text-gray-300">Contacter le Staff via le bot sur Discord</p>
            </div>
            <div class="ml-4 flex-shrink-0">
                <button id="close-notification" class="inline-flex text-gray-400 hover:text-gray-200">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
    
    <!-- Notification pour compte désactivé -->
    <div id="disabled-notification" class="notification">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <svg class="h-5 w-5 text-red-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                </svg>
            </div>
            <div class="ml-3">
                <p class="text-sm font-medium text-gray-100">Compte désactivé</p>
                <p class="mt-1 text-sm text-gray-300">Votre compte a été désactivé. Veuillez contacter un administrateur.</p>
            </div>
            <div class="ml-4 flex-shrink-0">
                <button id="close-disabled-notification" class="inline-flex text-gray-400 hover:text-gray-200">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const loginForm = document.querySelector('form');
            if (loginForm) {
                loginForm.addEventListener('submit', function() {
                    const submitButton = this.querySelector('button[type="submit"]');
                    submitButton.classList.add('loading');
                    submitButton.disabled = true;
                });
            }
            
            const alerts = document.querySelectorAll('.bg-red-900');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 1s ease-out';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 1000);
                }, 5000);
            });
            
            const forgotPasswordLink = document.getElementById('forgot-password');
            const notification = document.getElementById('notification');
            const closeNotification = document.getElementById('close-notification');
            
            forgotPasswordLink.addEventListener('click', function(e) {
                e.preventDefault();
                notification.classList.add('show');
                
                setTimeout(() => {
                    notification.classList.remove('show');
                }, 5000);
            });
            
            closeNotification.addEventListener('click', function() {
                notification.classList.remove('show');
            });
            
            // Gestion de la notification de compte désactivé
            const disabledNotification = document.getElementById('disabled-notification');
            const closeDisabledNotification = document.getElementById('close-disabled-notification');
            
            <?php if(isset($account_disabled) && $account_disabled): ?>
            // Afficher la notification de compte désactivé
            setTimeout(() => {
                disabledNotification.classList.add('show');
                
                setTimeout(() => {
                    disabledNotification.classList.remove('show');
                }, 8000);
            }, 500);
            <?php endif; ?>
            
            closeDisabledNotification.addEventListener('click', function() {
                disabledNotification.classList.remove('show');
            });
        });
    </script>
</body>
</html> 