<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

// Vérifier si l'utilisateur est connecté
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../../index.php");
    exit;
}

// Vérifier si l'utilisateur a les droits d'administration
if(!isset($_SESSION["role"]) || $_SESSION["role"] !== "administrateur"){
    header("location: ../../index.php");
    exit;
}

require_once "../../../config/db.php";

// Définir les variables et initialiser avec des valeurs vides
$prenom = $nom = $matricule = $grade = $role = $password = $confirm_password = "";
$prenom_err = $nom_err = $matricule_err = $grade_err = $password_err = $confirm_password_err = "";

// Traitement du formulaire lors de la soumission
if($_SERVER["REQUEST_METHOD"] == "POST"){
    
    // Valider le prénom
    if(empty(trim($_POST["prenom"]))){
        $prenom_err = "Veuillez entrer un prénom.";
    } else {
        $prenom = trim($_POST["prenom"]);
    }
    
    // Valider le nom
    if(empty(trim($_POST["nom"]))){
        $nom_err = "Veuillez entrer un nom.";
    } else {
        $nom = trim($_POST["nom"]);
    }
    
    // Valider le matricule
    if(empty(trim($_POST["matricule"]))){
        $matricule_err = "Veuillez entrer un matricule.";
    } else {
        // Vérifier si le matricule existe déjà
        $sql = "SELECT id FROM agents WHERE matricule = ?";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("s", $param_matricule);
            $param_matricule = trim($_POST["matricule"]);
            
            if($stmt->execute()){
                $stmt->store_result();
                
                if($stmt->num_rows == 1){
                    $matricule_err = "Ce matricule est déjà utilisé.";
                } else {
                    $matricule = trim($_POST["matricule"]);
                }
            } else {
                echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
            }
            
            $stmt->close();
        }
    }
    
    // Valider le grade
    if(empty(trim($_POST["grade"]))){
        $grade_err = "Veuillez sélectionner un grade.";
    } else {
        $grade = trim($_POST["grade"]);
    }
    
    // Récupérer le rôle
    $role = isset($_POST["role"]) ? trim($_POST["role"]) : "user";
    
    // Valider le mot de passe
    if(empty(trim($_POST["password"]))){
        $password_err = "Veuillez entrer un mot de passe.";     
    } elseif(strlen(trim($_POST["password"])) < 6){
        $password_err = "Le mot de passe doit contenir au moins 6 caractères.";
    } else {
        $password = trim($_POST["password"]);
    }
    
    // Valider la confirmation du mot de passe
    if(empty(trim($_POST["confirm_password"]))){
        $confirm_password_err = "Veuillez confirmer le mot de passe.";     
    } else {
        $confirm_password = trim($_POST["confirm_password"]);
        if(empty($password_err) && ($password != $confirm_password)){
            $confirm_password_err = "Les mots de passe ne correspondent pas.";
        }
    }
    
    // Vérifier les erreurs avant d'insérer dans la base de données
    if(empty($prenom_err) && empty($nom_err) && empty($matricule_err) && empty($grade_err) && empty($password_err) && empty($confirm_password_err)){
        
        // Préparer la requête d'insertion
        $sql = "INSERT INTO agents (prenom, nom, matricule, grade, role, mot_de_passe, status) VALUES (?, ?, ?, ?, ?, ?, 1)";
         
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("ssssss", $param_prenom, $param_nom, $param_matricule, $param_grade, $param_role, $param_password);
            
            // Définir les paramètres
            $param_prenom = $prenom;
            $param_nom = $nom;
            $param_matricule = $matricule;
            $param_grade = $grade;
            $param_role = $role;
            $param_password = password_hash($password, PASSWORD_DEFAULT); // Crée un hash du mot de passe
            
            // Exécuter la requête
            if($stmt->execute()){
                // Enregistrer l'action dans les logs
                $agent_id = $mysqli->insert_id;
                $admin_id = $_SESSION["id"];
                $action = "Création de l'agent #" . $agent_id . " (" . $prenom . " " . $nom . ")";
                
                $log_sql = "INSERT INTO logs (agent_id, action, date_action) VALUES (?, ?, NOW())";
                if($log_stmt = $mysqli->prepare($log_sql)){
                    $log_stmt->bind_param("is", $admin_id, $action);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                // Rediriger vers la page de liste des agents
                header("location: index.php?success=1");
                exit();
            } else {
                echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
            }
            
            $stmt->close();
        }
    }
}

// Récupérer la liste des grades pour le formulaire
$grades = [];
$sql_grades = "SELECT DISTINCT grade FROM agents ORDER BY FIELD(grade, 'Rookie', 'Deputy 1', 'Deputy 2', 'Deputy 3', 'Senior Deputy', 'Sergent 1', 'Sergent 2', 'Lieutenant', 'Shérif Adjoint', 'Shérif')";
if($result_grades = $mysqli->query($sql_grades)){
    while($row = $result_grades->fetch_assoc()){
        $grades[] = $row['grade'];
    }
    $result_grades->free();
}

// Fermer la connexion à la base de données
$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un agent - Administration MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #1e293b;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .form-input {
            width: 100%;
            padding: 0.6rem 0.75rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select {
            width: 100%;
            padding: 0.6rem 0.75rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.6rem 1.2rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
            transform: translateY(-1px);
        }
        
        .btn-secondary {
            background-color: #4b5563;
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: #374151;
            transform: translateY(-1px);
        }
        
        .invalid-feedback {
            color: #f87171;
            font-size: 0.75rem;
            margin-top: 0.25rem;
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-900 to-slate-800">
    <?php include_once('../../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">Ajouter un agent</h1>
                <p class="text-gray-400 mt-1">Créer un nouveau compte agent dans le système</p>
            </div>
            
            <a href="index.php" class="btn btn-secondary">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Retour à la liste
            </a>
        </div>
        
        <div class="card p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="prenom" class="block text-sm font-medium text-gray-400 mb-1">Prénom</label>
                        <input type="text" id="prenom" name="prenom" class="form-input <?php echo (!empty($prenom_err)) ? 'border-red-500' : ''; ?>" value="<?php echo $prenom; ?>">
                        <?php if(!empty($prenom_err)): ?>
                            <div class="invalid-feedback"><?php echo $prenom_err; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <label for="nom" class="block text-sm font-medium text-gray-400 mb-1">Nom</label>
                        <input type="text" id="nom" name="nom" class="form-input <?php echo (!empty($nom_err)) ? 'border-red-500' : ''; ?>" value="<?php echo $nom; ?>">
                        <?php if(!empty($nom_err)): ?>
                            <div class="invalid-feedback"><?php echo $nom_err; ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="matricule" class="block text-sm font-medium text-gray-400 mb-1">Matricule</label>
                        <input type="text" id="matricule" name="matricule" class="form-input <?php echo (!empty($matricule_err)) ? 'border-red-500' : ''; ?>" value="<?php echo $matricule; ?>">
                        <?php if(!empty($matricule_err)): ?>
                            <div class="invalid-feedback"><?php echo $matricule_err; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mb-4">
                        <label for="grade" class="block text-sm font-medium text-gray-300 mb-1">Grade</label>
                        <select id="grade" name="grade" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="Rookie">Rookie</option>
                            <option value="Deputy 1">Deputy 1</option>
                            <option value="Deputy 2">Deputy 2</option>
                            <option value="Deputy 3">Deputy 3</option>
                            <option value="Senior Deputy">Senior Deputy</option>
                            <option value="Sergent 1">Sergent 1</option>
                            <option value="Sergent 2">Sergent 2</option>
                            <option value="Lieutenant">Lieutenant</option>
                            <option value="Shérif Adjoint">Shérif Adjoint</option>
                            <option value="Shérif">Shérif</option>
                        </select>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-400 mb-1">Mot de passe</label>
                        <input type="password" id="password" name="password" class="form-input <?php echo (!empty($password_err)) ? 'border-red-500' : ''; ?>">
                        <?php if(!empty($password_err)): ?>
                            <div class="invalid-feedback"><?php echo $password_err; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-400 mb-1">Confirmer le mot de passe</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-input <?php echo (!empty($confirm_password_err)) ? 'border-red-500' : ''; ?>">
                        <?php if(!empty($confirm_password_err)): ?>
                            <div class="invalid-feedback"><?php echo $confirm_password_err; ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-400 mb-1">Rôle</label>
                    <div class="space-y-2">
                        <div class="flex items-center">
                            <input type="radio" id="role_user" name="role" value="user" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-500 rounded" <?php echo $role == "user" ? "checked" : ""; ?>>
                            <label for="role_user" class="ml-2 block text-sm text-gray-300">Agent standard</label>
                        </div>
                        <div class="flex items-center">
                            <input type="radio" id="role_moderateur" name="role" value="moderateur" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-500 rounded" <?php echo $role == "moderateur" ? "checked" : ""; ?>>
                            <label for="role_moderateur" class="ml-2 block text-sm text-gray-300">Modérateur</label>
                        </div>
                        <div class="flex items-center">
                            <input type="radio" id="role_administrateur" name="role" value="administrateur" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-500 rounded" <?php echo $role == "administrateur" ? "checked" : ""; ?>>
                            <label for="role_administrateur" class="ml-2 block text-sm text-gray-300">Administrateur</label>
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 pt-4 border-t border-gray-700">
                    <a href="index.php" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-primary">
                        <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        Créer l'agent
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'admin';
            const navLinks = document.querySelectorAll('.nav-link');
            
            navLinks.forEach(link => {
                if (link.dataset.page === currentPage) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html> 