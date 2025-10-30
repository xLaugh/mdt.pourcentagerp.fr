<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Initialisation des variables
$prenom = $nom = $ethnie = $date_naissance = $lieu_naissance = $telephone = $travail = $photo_identite = "";
$driver_licence = $weapon_licence = $bracelet_electronique = 0;
$error = $success = "";
$photo_type = "lien"; // Par défaut, on utilise un lien

// Traitement du formulaire
if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Validation des champs obligatoires
    if(empty(trim($_POST["prenom"]))){
        $error = "Veuillez entrer un prénom.";
    } else {
        $prenom = trim($_POST["prenom"]);
    }
    
    if(empty(trim($_POST["nom"]))){
        $error = "Veuillez entrer un nom.";
    } else {
        $nom = trim($_POST["nom"]);
    }
    
    // Récupération des autres champs
    $ethnie = !empty($_POST["ethnie"]) ? trim($_POST["ethnie"]) : "";
    $date_naissance = !empty($_POST["date_naissance"]) ? trim($_POST["date_naissance"]) : NULL;
    $lieu_naissance = !empty($_POST["lieu_naissance"]) ? trim($_POST["lieu_naissance"]) : "";
    $telephone = !empty($_POST["telephone"]) ? trim($_POST["telephone"]) : "";
    $travail = !empty($_POST["travail"]) ? trim($_POST["travail"]) : "";
    $driver_licence = isset($_POST["driver_licence"]) ? 1 : 0;
    $weapon_licence = isset($_POST["weapon_licence"]) ? 1 : 0;
    $bracelet_electronique = isset($_POST["bracelet_electronique"]) ? 1 : 0;
    $sexe = isset($_POST["sexe"]) ? intval($_POST["sexe"]) : NULL;
    $photo_type = isset($_POST["photo_type"]) ? trim($_POST["photo_type"]) : "lien";
    
    // Traitement de la photo d'identité
    if($photo_type == "lien" && !empty($_POST["photo_lien"])) {
        $photo_identite = trim($_POST["photo_lien"]);
    } elseif($photo_type == "upload" && isset($_FILES["photo_upload"]) && $_FILES["photo_upload"]["error"] == 0) {
        // Vérifier la taille du fichier (max 1Mo)
        if($_FILES["photo_upload"]["size"] <= 1048576) {
            // Vérifier le type de fichier
            $allowed_types = ["image/jpeg", "image/png", "image/gif"];
            if(in_array($_FILES["photo_upload"]["type"], $allowed_types)) {
                // Créer un nom de fichier unique
                $upload_dir = "../../uploads/photos/";
                if(!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES["photo_upload"]["name"], PATHINFO_EXTENSION);
                $new_filename = uniqid() . "." . $file_extension;
                $upload_path = $upload_dir . $new_filename;
                
                if(move_uploaded_file($_FILES["photo_upload"]["tmp_name"], $upload_path)) {
                    $photo_identite = "uploads/photos/" . $new_filename;
                } else {
                    $error = "Erreur lors du téléchargement de l'image.";
                }
            } else {
                $error = "Seuls les fichiers JPEG, PNG et GIF sont autorisés.";
            }
        } else {
            $error = "La taille de l'image ne doit pas dépasser 1Mo.";
        }
    }
    
    // Si pas d'erreur, insérer dans la base de données
    if(empty($error)){
        $sql = "INSERT INTO citoyens (prenom, nom, ethnie, date_naissance, lieu_naissance, telephone, travail, driver_licence, weapon_licence, bracelet_electronique, photo_identite, sexe) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("sssssssiissi", $prenom, $nom, $ethnie, $date_naissance, $lieu_naissance, $telephone, $travail, $driver_licence, $weapon_licence, $bracelet_electronique, $photo_identite, $sexe);
            
            if($stmt->execute()){
                // Redirection vers la page de détails du citoyen avec un message de succès
                header("location: details.php?id=" . $stmt->insert_id . "&success=1");
                exit;
            } else {
                $error = "Une erreur est survenue lors de l'enregistrement: " . $stmt->error;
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
    <title>Ajouter un citoyen - MDT Shérif</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #374151;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .form-input {
            width: 100%;
            background-color: #4b5563;
            border: 1px solid #6b7280;
            border-radius: 0.375rem;
            padding: 0.5rem 0.75rem;
            color: #f3f4f6;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #d1d5db;
            margin-bottom: 0.5rem;
        }
        
        .form-checkbox {
            width: 1rem;
            height: 1rem;
            border-radius: 0.25rem;
            background-color: #4b5563;
            border: 1px solid #6b7280;
            margin-right: 0.5rem;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Ajouter un citoyen</h1>
            <a href="index.php" class="text-gray-400 hover:text-white flex items-center">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Retour à la liste
            </a>
        </div>
        
        <?php if(!empty($error)): ?>
        <div class="bg-red-900 text-white p-4 rounded-md mb-6 alert">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <?php if(!empty($success)): ?>
        <div class="bg-green-900 text-white p-4 rounded-md mb-6 alert">
            <?php echo $success; ?>
        </div>
        <?php endif; ?>
        
        <div class="card p-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" enctype="multipart/form-data" class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div>
                        <label for="prenom" class="form-label">Prénom <span class="text-red-500">*</span></label>
                        <input type="text" name="prenom" id="prenom" class="form-input" value="<?php echo htmlspecialchars($prenom); ?>" required>
                    </div>
                    
                    <div>
                        <label for="nom" class="form-label">Nom <span class="text-red-500">*</span></label>
                        <input type="text" name="nom" id="nom" class="form-input" value="<?php echo htmlspecialchars($nom); ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label for="date_naissance" class="block text-sm font-medium mb-1">Date de naissance</label>
                        <input type="date" id="date_naissance" name="date_naissance" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                    </div>
                    
                    <div>
                        <label for="lieu_naissance" class="form-label">Lieu de naissance</label>
                        <input type="text" name="lieu_naissance" id="lieu_naissance" class="form-input" value="<?php echo htmlspecialchars($lieu_naissance); ?>">
                    </div>
                    
                    <div>
                        <label for="ethnie" class="form-label">Ethnie</label>
                        <input type="text" name="ethnie" id="ethnie" class="form-input" value="<?php echo htmlspecialchars($ethnie); ?>">
                    </div>
                    
                    <div>
                        <label for="telephone" class="form-label">Téléphone</label>
                        <input type="text" name="telephone" id="telephone" class="form-input" value="<?php echo htmlspecialchars($telephone); ?>">
                    </div>
                    
                    <div>
                        <label for="travail" class="form-label">Profession</label>
                        <input type="text" name="travail" id="travail" class="form-input" value="<?php echo htmlspecialchars($travail); ?>">
                    </div>
                    
                    <div>
                        <label class="form-label">Photo d'identité</label>
                        <div class="flex space-x-4 mb-2">
                            <label class="inline-flex items-center">
                                <input type="radio" name="photo_type" value="lien" class="form-radio" <?php echo $photo_type == "lien" ? "checked" : ""; ?> onchange="togglePhotoInput()">
                                <span class="ml-2">Lien URL</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="photo_type" value="upload" class="form-radio" <?php echo $photo_type == "upload" ? "checked" : ""; ?> onchange="togglePhotoInput()">
                                <span class="ml-2">Télécharger</span>
                            </label>
                        </div>
                        
                        <div id="photo_lien_container" class="<?php echo $photo_type == "lien" ? "" : "hidden"; ?>">
                            <input type="text" name="photo_lien" id="photo_lien" class="form-input" value="<?php echo htmlspecialchars($photo_identite); ?>" placeholder="https://exemple.com/photo.jpg">
                        </div>
                        
                        <div id="photo_upload_container" class="<?php echo $photo_type == "upload" ? "" : "hidden"; ?>">
                            <input type="file" name="photo_upload" id="photo_upload" class="form-input" accept="image/jpeg,image/png,image/gif">
                            <p class="text-xs text-gray-400 mt-1">Formats acceptés: JPEG, PNG, GIF. Taille max: 1Mo</p>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label for="sexe" class="block text-sm font-medium mb-1">Sexe</label>
                        <div class="flex space-x-4">
                            <div class="flex items-center">
                                <input type="radio" name="sexe" id="sexe_m" value="0" class="form-radio" checked>
                                <label for="sexe_m" class="ml-2">Homme</label>
                            </div>
                            <div class="flex items-center">
                                <input type="radio" name="sexe" id="sexe_f" value="1" class="form-radio">
                                <label for="sexe_f" class="ml-2">Femme</label>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card bg-gray-800 p-4 mb-6">
                    <h3 class="text-lg font-medium mb-4">Licences et statut</h3>
                    
                    <div class="space-y-3">
                        <div class="flex items-center">
                            <input type="checkbox" name="driver_licence" id="driver_licence" class="form-checkbox" <?php echo $driver_licence ? 'checked' : ''; ?>>
                            <label for="driver_licence" class="ml-2">Permis de conduire</label>
                        </div>
                        
                        <div class="flex items-center">
                            <input type="checkbox" name="weapon_licence" id="weapon_licence" class="form-checkbox" <?php echo $weapon_licence ? 'checked' : ''; ?>>
                            <label for="weapon_licence" class="ml-2">Permis de port d'arme</label>
                        </div>
                        
                        <div class="flex items-center">
                            <input type="checkbox" name="bracelet_electronique" id="bracelet_electronique" class="form-checkbox" <?php echo $bracelet_electronique ? 'checked' : ''; ?>>
                            <label for="bracelet_electronique" class="ml-2">Bracelet électronique</label>
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md">
                        Enregistrer le citoyen
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function togglePhotoInput() {
            const photoType = document.querySelector('input[name="photo_type"]:checked').value;
            const lienContainer = document.getElementById('photo_lien_container');
            const uploadContainer = document.getElementById('photo_upload_container');
            
            if (photoType === 'lien') {
                lienContainer.classList.remove('hidden');
                uploadContainer.classList.add('hidden');
            } else {
                lienContainer.classList.add('hidden');
                uploadContainer.classList.remove('hidden');
            }
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 1s ease-out';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 1000);
                }, 5000);
            });
        });
    </script>
</body>
</html> 