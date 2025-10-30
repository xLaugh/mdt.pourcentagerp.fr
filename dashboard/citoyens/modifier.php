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

// Vérifier si l'ID est fourni
if(!isset($_GET["id"]) || empty($_GET["id"])){
    header("location: index.php");
    exit;
}

$id = intval($_GET["id"]);
$citoyen = null;
$error = $success = "";
$photo_type = "lien"; // Par défaut, on utilise un lien

// Récupérer les informations du citoyen
$sql = "SELECT * FROM citoyens WHERE id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $citoyen = $result->fetch_assoc();
        } else {
            // Citoyen non trouvé
            header("location: index.php");
            exit;
        }
    }
    
    $stmt->close();
}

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
    $photo_type = isset($_POST["photo_type"]) ? trim($_POST["photo_type"]) : "lien";
    $photo_identite = $citoyen["photo_identite"]; // Garder l'ancienne photo par défaut
    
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
    
    // Si pas d'erreur, mettre à jour dans la base de données
    if(empty($error)){
        $sql = "UPDATE citoyens SET prenom = ?, nom = ?, ethnie = ?, date_naissance = ?, lieu_naissance = ?, telephone = ?, travail = ?, driver_licence = ?, weapon_licence = ?, bracelet_electronique = ?, photo_identite = ? WHERE id = ?";
        
        if($stmt = $mysqli->prepare($sql)){
            $stmt->bind_param("ssssssiiiisi", $prenom, $nom, $ethnie, $date_naissance, $lieu_naissance, $telephone, $travail, $driver_licence, $weapon_licence, $bracelet_electronique, $photo_identite, $id);
            
            if($stmt->execute()){
                // Redirection vers la page de détails du citoyen avec un message de succès
                header("location: details.php?id=" . $id . "&success=1");
                exit;
            } else {
                $error = "Une erreur est survenue lors de la mise à jour.";
            }
            
            $stmt->close();
        }
    }
    
    $mysqli->close();
}

// Fonction pour formater la date
function formatDate($date) {
    return date("d/m/Y", strtotime($date));
}

// Fonction pour afficher le statut des licences
function licenceStatus($status) {
    if($status == 1) {
        return '<span class="badge badge-green">Valide</span>';
    } else {
        return '<span class="badge badge-red">Non valide</span>';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier un citoyen - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f3f4f6;
            font-weight: 400;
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
        
        h1, h2, h3, h4, h5, h6 {
            font-weight: 600;
        }
        
        .font-semibold {
            font-weight: 600;
        }
        
        .font-bold {
            font-weight: 700;
        }
        
        .text-sm {
            font-size: 0.875rem;
        }
        
        .text-lg {
            font-size: 1.125rem;
        }
        
        .text-xl {
            font-size: 1.25rem;
        }
        
        .text-2xl {
            font-size: 1.5rem;
        }
        
        .text-3xl {
            font-size: 1.875rem;
        }
    </style>
</head>
<body class="bg-gray-900 text-white">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="container mx-auto px-4 py-8 ml-64">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Modifier un citoyen</h1>
            <a href="details.php?id=<?php echo $id; ?>" class="flex items-center text-sm text-blue-400 hover:text-blue-300">
                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Retour aux détails
            </a>
        </div>
        
        <?php if(!empty($error)): ?>
        <div class="alert bg-red-600 text-white p-4 rounded-md mb-6">
            <?php echo $error; ?>
        </div>
        <?php endif; ?>
        
        <div class="card bg-gray-800 p-6 rounded-lg shadow-lg">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . "?id=" . $id; ?>" method="post" enctype="multipart/form-data">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div>
                        <label for="prenom" class="block text-sm font-medium text-gray-300 mb-2">Prénom <span class="text-red-500">*</span></label>
                        <input type="text" name="prenom" id="prenom" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['prenom']); ?>" required>
                    </div>
                    
                    <div>
                        <label for="nom" class="block text-sm font-medium text-gray-300 mb-2">Nom <span class="text-red-500">*</span></label>
                        <input type="text" name="nom" id="nom" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['nom']); ?>" required>
                    </div>
                    
                    <div>
                        <label for="ethnie" class="block text-sm font-medium text-gray-300 mb-2">Ethnie</label>
                        <input type="text" name="ethnie" id="ethnie" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['ethnie']); ?>">
                    </div>
                    
                    <div>
                        <label for="date_naissance" class="block text-sm font-medium text-gray-300 mb-2">Date de naissance</label>
                        <input type="date" name="date_naissance" id="date_naissance" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo $citoyen['date_naissance']; ?>">
                    </div>
                    
                    <div>
                        <label for="lieu_naissance" class="block text-sm font-medium text-gray-300 mb-2">Lieu de naissance</label>
                        <input type="text" name="lieu_naissance" id="lieu_naissance" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['lieu_naissance']); ?>">
                    </div>
                    
                    <div>
                        <label for="telephone" class="block text-sm font-medium text-gray-300 mb-2">Téléphone</label>
                        <input type="text" name="telephone" id="telephone" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['telephone']); ?>">
                    </div>
                    
                    <div>
                        <label for="travail" class="block text-sm font-medium text-gray-300 mb-2">Profession</label>
                        <input type="text" name="travail" id="travail" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['travail']); ?>">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Photo d'identité</label>
                        <div class="flex space-x-4 mb-2">
                            <label class="inline-flex items-center">
                                <input type="radio" name="photo_type" value="lien" class="form-radio" checked onchange="togglePhotoInput()">
                                <span class="ml-2">Lien URL</span>
                            </label>
                            <label class="inline-flex items-center">
                                <input type="radio" name="photo_type" value="upload" class="form-radio" onchange="togglePhotoInput()">
                                <span class="ml-2">Télécharger</span>
                            </label>
                        </div>
                        
                        <div id="photo_lien_container">
                            <input type="text" name="photo_lien" id="photo_lien" class="block w-full rounded-md py-2 px-3 text-black bg-white" value="<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" placeholder="https://exemple.com/photo.jpg">
                        </div>
                        
                        <div id="photo_upload_container" class="hidden">
                            <input type="file" name="photo_upload" id="photo_upload" class="block w-full rounded-md py-2 px-3 text-black bg-white" accept="image/jpeg,image/png,image/gif">
                            <p class="text-xs text-gray-400 mt-1">Formats acceptés: JPEG, PNG, GIF. Taille max: 1Mo</p>
                        </div>
                        
                        <?php if(!empty($citoyen['photo_identite'])): ?>
                        <div class="mt-2">
                            <p class="text-sm text-gray-400 mb-1">Photo actuelle:</p>
                            <img src="../../<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" alt="Photo" class="w-24 h-24 object-cover rounded-md border border-gray-700">
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Champ pour le sexe -->
                    <div class="mb-4">
                        <label for="sexe" class="block text-sm font-medium mb-1">Sexe</label>
                        <div class="flex space-x-4">
                            <div class="flex items-center">
                                <input type="radio" name="sexe" id="sexe_m" value="0" class="form-radio" <?php echo ($citoyen['sexe'] === 0 || $citoyen['sexe'] === '0') ? 'checked' : ''; ?>>
                                <label for="sexe_m" class="ml-2">Homme</label>
                            </div>
                            <div class="flex items-center">
                                <input type="radio" name="sexe" id="sexe_f" value="1" class="form-radio" <?php echo ($citoyen['sexe'] === 1 || $citoyen['sexe'] === '1') ? 'checked' : ''; ?>>
                                <label for="sexe_f" class="ml-2">Femme</label>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="card bg-gray-700 p-4 mb-6 rounded-md">
                    <h3 class="text-lg font-medium mb-4">Licences et statut</h3>
                    
                    <div class="space-y-3">
                        <div class="flex items-center">
                            <input type="checkbox" name="driver_licence" id="driver_licence" class="form-checkbox" <?php echo $citoyen['driver_licence'] ? 'checked' : ''; ?>>
                            <label for="driver_licence" class="ml-2">Permis de conduire</label>
                        </div>
                        
                        <div class="flex items-center">
                            <input type="checkbox" name="weapon_licence" id="weapon_licence" class="form-checkbox" <?php echo $citoyen['weapon_licence'] ? 'checked' : ''; ?>>
                            <label for="weapon_licence" class="ml-2">Permis de port d'arme</label>
                        </div>
                        
                        <div class="flex items-center">
                            <input type="checkbox" name="bracelet_electronique" id="bracelet_electronique" class="form-checkbox" <?php echo $citoyen['bracelet_electronique'] ? 'checked' : ''; ?>>
                            <label for="bracelet_electronique" class="ml-2">Bracelet électronique</label>
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end">
                    <a href="details.php?id=<?php echo $id; ?>" class="bg-gray-700 hover:bg-gray-600 text-white font-medium py-2 px-4 rounded-md mr-2">
                        Annuler
                    </a>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md">
                        Enregistrer les modifications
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