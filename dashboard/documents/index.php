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

// Vérifier les permissions pour l'upload
$can_upload = false;
$grades_autorises = ["Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
if($_SESSION["role"] == "administrateur" || in_array($_SESSION["grade"], $grades_autorises)) {
    $can_upload = true;
}

// Traitement de l'upload de document
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] == "upload") {
    if(!$can_upload) {
        $_SESSION['message'] = "Vous n'avez pas les droits nécessaires pour uploader des documents.";
        $_SESSION['message_type'] = "danger";
    } else {
        if(isset($_FILES["document"]) && $_FILES["document"]["error"] == 0) {
            $file = $_FILES["document"];
            $fileName = $file["name"];
            $fileSize = $file["size"];
            $fileTmpName = $file["tmp_name"];
            $fileType = $file["type"];
            $categorie = isset($_POST["categorie"]) ? trim($_POST["categorie"]) : "Général";
            
            // Vérifier le type de fichier (PDF uniquement)
            $allowedTypes = ["application/pdf"];
            if(!in_array($fileType, $allowedTypes)) {
                $_SESSION['message'] = "Seuls les fichiers PDF sont autorisés.";
                $_SESSION['message_type'] = "danger";
            } else {
                // Vérifier la taille (max 10MB)
                if($fileSize > 10 * 1024 * 1024) {
                    $_SESSION['message'] = "Le fichier est trop volumineux. Taille maximum : 10MB.";
                    $_SESSION['message_type'] = "danger";
                } else {
                    // Créer le dossier uploads s'il n'existe pas
                    $uploadDir = "../../uploads/documents/";
                    if(!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    
                    // Générer un nom de fichier unique
                    $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                    $uniqueFileName = uniqid() . '_' . time() . '.' . $fileExtension;
                    $uploadPath = $uploadDir . $uniqueFileName;
                    
                    if(move_uploaded_file($fileTmpName, $uploadPath)) {
                        // Enregistrer dans la base de données
                        $sql = "INSERT INTO documents (nom_original, nom_fichier, taille, type, categorie, agent_id, date_upload) VALUES (?, ?, ?, ?, ?, ?, NOW())";
                        if($stmt = $mysqli->prepare($sql)) {
                            $stmt->bind_param("sssssi", $fileName, $uniqueFileName, $fileSize, $fileType, $categorie, $_SESSION['id']);
                            
                            if($stmt->execute()) {
                                // Enregistrer l'action dans les logs
                                $description = "Upload du document: $fileName (catégorie: $categorie)";
                                $ip = $_SERVER['REMOTE_ADDR'];
                                $agent_id = $_SESSION['id'];
                                
                                $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
                                if($log_stmt = $mysqli->prepare($log_sql)) {
                                    $action = "Upload de document";
                                    $log_stmt->bind_param("isss", $agent_id, $action, $description, $ip);
                                    $log_stmt->execute();
                                    $log_stmt->close();
                                }
                                
                                $_SESSION['message'] = "Document uploadé avec succès.";
                                $_SESSION['message_type'] = "success";
                            } else {
                                $_SESSION['message'] = "Erreur lors de l'enregistrement en base de données.";
                                $_SESSION['message_type'] = "danger";
                            }
                            
                            $stmt->close();
                        }
                    } else {
                        $_SESSION['message'] = "Erreur lors de l'upload du fichier.";
                        $_SESSION['message_type'] = "danger";
                    }
                }
            }
        } else {
            $_SESSION['message'] = "Aucun fichier sélectionné ou erreur lors de l'upload.";
            $_SESSION['message_type'] = "danger";
        }
    }
    
    header("location: index.php");
    exit;
}

// Traitement de la modification de document
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] == "modifier") {
    if(!$can_upload) {
        $_SESSION['message'] = "Vous n'avez pas les droits nécessaires pour modifier des documents.";
        $_SESSION['message_type'] = "danger";
    } else {
        $document_id = intval($_POST["document_id"]);
        $categorie = isset($_POST["categorie"]) ? trim($_POST["categorie"]) : "Général";
        
        if(isset($_FILES["document"]) && $_FILES["document"]["error"] == 0) {
            $file = $_FILES["document"];
            $fileName = $file["name"];
            $fileSize = $file["size"];
            $fileTmpName = $file["tmp_name"];
            $fileType = $file["type"];
            
            // Vérifier le type de fichier (PDF uniquement)
            $allowedTypes = ["application/pdf"];
            if(!in_array($fileType, $allowedTypes)) {
                $_SESSION['message'] = "Seuls les fichiers PDF sont autorisés.";
                $_SESSION['message_type'] = "danger";
            } else {
                // Vérifier la taille (max 10MB)
                if($fileSize > 10 * 1024 * 1024) {
                    $_SESSION['message'] = "Le fichier est trop volumineux. Taille maximum : 10MB.";
                    $_SESSION['message_type'] = "danger";
                } else {
                    // Récupérer l'ancien fichier pour le supprimer
                    $sql_get = "SELECT nom_fichier FROM documents WHERE id = ?";
                    if($stmt_get = $mysqli->prepare($sql_get)) {
                        $stmt_get->bind_param("i", $document_id);
                        if($stmt_get->execute()) {
                            $result = $stmt_get->get_result();
                            if($row = $result->fetch_assoc()) {
                                $ancien_fichier = $row['nom_fichier'];
                                $ancien_path = "../../uploads/documents/" . $ancien_fichier;
                                
                                // Supprimer l'ancien fichier
                                if(file_exists($ancien_path)) {
                                    unlink($ancien_path);
                                }
                            }
                        }
                        $stmt_get->close();
                    }
                    
                    // Générer un nouveau nom de fichier unique
                    $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                    $uniqueFileName = uniqid() . '_' . time() . '.' . $fileExtension;
                    $uploadPath = "../../uploads/documents/" . $uniqueFileName;
                    
                    if(move_uploaded_file($fileTmpName, $uploadPath)) {
                        // Mettre à jour dans la base de données
                        $sql = "UPDATE documents SET nom_original = ?, nom_fichier = ?, taille = ?, type = ?, categorie = ?, date_modification = NOW() WHERE id = ?";
                        if($stmt = $mysqli->prepare($sql)) {
                            $stmt->bind_param("sssssi", $fileName, $uniqueFileName, $fileSize, $fileType, $categorie, $document_id);
                            
                            if($stmt->execute()) {
                                // Enregistrer l'action dans les logs
                                $description = "Modification du document ID: $document_id - Nouveau fichier: $fileName";
                                $ip = $_SERVER['REMOTE_ADDR'];
                                $agent_id = $_SESSION['id'];
                                
                                $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
                                if($log_stmt = $mysqli->prepare($log_sql)) {
                                    $action = "Modification de document";
                                    $log_stmt->bind_param("isss", $agent_id, $action, $description, $ip);
                                    $log_stmt->execute();
                                    $log_stmt->close();
                                }
                                
                                $_SESSION['message'] = "Document modifié avec succès.";
                                $_SESSION['message_type'] = "success";
                            } else {
                                $_SESSION['message'] = "Erreur lors de la modification en base de données.";
                                $_SESSION['message_type'] = "danger";
                            }
                            
                            $stmt->close();
                        }
                    } else {
                        $_SESSION['message'] = "Erreur lors de l'upload du nouveau fichier.";
                        $_SESSION['message_type'] = "danger";
                    }
                }
            }
        } else {
            // Modification de la catégorie uniquement
            $sql = "UPDATE documents SET categorie = ?, date_modification = NOW() WHERE id = ?";
            if($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("si", $categorie, $document_id);
                
                if($stmt->execute()) {
                    $_SESSION['message'] = "Catégorie modifiée avec succès.";
                    $_SESSION['message_type'] = "success";
                } else {
                    $_SESSION['message'] = "Erreur lors de la modification de la catégorie.";
                    $_SESSION['message_type'] = "danger";
                }
                
                $stmt->close();
            }
        }
    }
    
    header("location: index.php");
    exit;
}

// Traitement de la suppression de document
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["action"]) && $_POST["action"] == "supprimer") {
    $can_delete = false;
    $grades_delete = ["Lieutenant", "Shérif Adjoint", "Shérif"];
    if($_SESSION["role"] == "administrateur" || in_array($_SESSION["grade"], $grades_delete)) {
        $can_delete = true;
    }
    
    if(!$can_delete) {
        $_SESSION['message'] = "Vous n'avez pas les droits nécessaires pour supprimer des documents.";
        $_SESSION['message_type'] = "danger";
    } else {
        $document_id = intval($_POST["document_id"]);
        
        // Récupérer le fichier pour le supprimer
        $sql_get = "SELECT nom_fichier FROM documents WHERE id = ?";
        if($stmt_get = $mysqli->prepare($sql_get)) {
            $stmt_get->bind_param("i", $document_id);
            if($stmt_get->execute()) {
                $result = $stmt_get->get_result();
                if($row = $result->fetch_assoc()) {
                    $fichier = $row['nom_fichier'];
                    $fichier_path = "../../uploads/documents/" . $fichier;
                    
                    // Supprimer le fichier physique
                    if(file_exists($fichier_path)) {
                        unlink($fichier_path);
                    }
                    
                    // Supprimer de la base de données
                    $sql = "DELETE FROM documents WHERE id = ?";
                    if($stmt = $mysqli->prepare($sql)) {
                        $stmt->bind_param("i", $document_id);
                        
                        if($stmt->execute()) {
                            // Enregistrer l'action dans les logs
                            $description = "Suppression du document ID: $document_id - Fichier: $fichier";
                            $ip = $_SERVER['REMOTE_ADDR'];
                            $agent_id = $_SESSION['id'];
                            
                            $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
                            if($log_stmt = $mysqli->prepare($log_sql)) {
                                $action = "Suppression de document";
                                $log_stmt->bind_param("isss", $agent_id, $action, $description, $ip);
                                $log_stmt->execute();
                                $log_stmt->close();
                            }
                            
                            $_SESSION['message'] = "Document supprimé avec succès.";
                            $_SESSION['message_type'] = "success";
                        } else {
                            $_SESSION['message'] = "Erreur lors de la suppression en base de données.";
                            $_SESSION['message_type'] = "danger";
                        }
                        
                        $stmt->close();
                    }
                }
            }
            $stmt_get->close();
        }
    }
    
    header("location: index.php");
    exit;
}

// Récupérer la liste des documents avec filtrage par catégorie
$filter_categorie = isset($_GET['categorie']) ? $_GET['categorie'] : 'all';
$documents = [];

$sql = "SELECT d.*, a.prenom as agent_prenom, a.nom as agent_nom 
        FROM documents d 
        LEFT JOIN agents a ON d.agent_id = a.id";

if($filter_categorie != 'all') {
    $sql .= " WHERE d.categorie = ?";
    $sql .= " ORDER BY d.date_upload DESC";
    
    if($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("s", $filter_categorie);
        if($stmt->execute()) {
            $result = $stmt->get_result();
            while($row = $result->fetch_assoc()) {
                $documents[] = $row;
            }
        }
        $stmt->close();
    }
} else {
    $sql .= " ORDER BY d.date_upload DESC";
    
    if($result = $mysqli->query($sql)) {
        while($row = $result->fetch_assoc()) {
            $documents[] = $row;
        }
        $result->free();
    }
}

// Récupérer la liste des catégories pour le filtre
$categories = [];
$sql_categories = "SELECT DISTINCT categorie FROM documents ORDER BY categorie";
if($result_categories = $mysqli->query($sql_categories)) {
    while($row = $result_categories->fetch_assoc()) {
        $categories[] = $row['categorie'];
    }
    $result_categories->free();
}

if($result = $mysqli->query($sql)) {
    while($row = $result->fetch_assoc()) {
        $documents[] = $row;
    }
    $result->free();
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents - MDT</title>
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
        
        .document-card {
            background-color: #374151;
            border-radius: 0.75rem;
            transition: all 0.2s ease;
            border: 1px solid #4b5563;
        }
        
        .document-card {
            position: relative;
        }
        
        .document-card:hover {
            background-color: #4b5563;
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        .document-card:hover .action-buttons {
            opacity: 1;
        }
        
        .action-buttons {
            opacity: 0;
            transition: opacity 0.2s ease;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
        }
        
        .modal-content {
            background-color: #1f2937;
            margin: 2% auto;
            padding: 0;
            border-radius: 0.75rem;
            width: 90%;
            height: 90%;
            position: relative;
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            position: absolute;
            right: 20px;
            top: 10px;
            z-index: 1001;
        }
        
        .close:hover,
        .close:focus {
            color: #fff;
            text-decoration: none;
            cursor: pointer;
        }
        
        .pdf-viewer {
            width: 100%;
            height: 100%;
            border-radius: 0.75rem;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">Documents</h1>
                <p class="text-gray-400 mt-1">Gestion et consultation des documents PDF</p>
            </div>
            
            <?php if($can_upload): ?>
            <button id="btnUpload" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">
                <svg class="w-5 h-5 mr-2 inline" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                Ajouter un document
            </button>
            <?php endif; ?>
        </div>
        
        <!-- Filtre par catégorie -->
        <div class="bg-gray-800 rounded-md p-4 mb-6">
            <form action="index.php" method="GET" class="flex space-x-4">
                <div class="flex-1">
                    <label for="categorie" class="block text-sm font-medium text-gray-400 mb-1">Filtrer par catégorie</label>
                    <select name="categorie" id="categorie" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                        <option value="all" <?php echo $filter_categorie == 'all' ? 'selected' : ''; ?>>Toutes les catégories</option>
                        <?php foreach($categories as $categorie): ?>
                        <option value="<?php echo htmlspecialchars($categorie); ?>" <?php echo $filter_categorie == $categorie ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($categorie); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Filtrer</button>
                    <?php if($filter_categorie != 'all'): ?>
                    <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md ml-2">Réinitialiser</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <?php if(isset($_SESSION['message'])): ?>
        <div class="bg-<?php echo $_SESSION['message_type'] == 'success' ? 'green' : 'red'; ?>-600 text-white px-4 py-3 rounded-md mb-6 alert">
            <?php echo $_SESSION['message']; ?>
        </div>
        <?php 
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);
        endif; 
        ?>
        
        <!-- Modal pour l'upload -->
        <div id="uploadModal" class="modal">
            <div class="modal-content p-6">
                <span class="close">&times;</span>
                <h2 class="text-2xl font-bold mb-6">Ajouter un document</h2>
                
                <form action="index.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload">
                    
                    <div class="mb-4">
                        <label for="document" class="block text-sm font-medium mb-2">Sélectionner un fichier PDF</label>
                        <input type="file" id="document" name="document" accept=".pdf" required class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                        <p class="text-sm text-gray-400 mt-1">Taille maximum : 10MB</p>
                    </div>
                    
                    <div class="mb-6">
                        <label for="categorie" class="block text-sm font-medium mb-2">Catégorie</label>
                        <select name="categorie" id="categorie" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                            <option value="Général">Général</option>
                            <option value="Procédures">Procédures</option>
                            <option value="Formation">Formation</option>
                            <option value="Règlementation">Règlementation</option>
                            <option value="Rapports">Rapports</option>
                            <option value="Autre">Autre</option>
                        </select>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" id="btnCancelUpload" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">Annuler</button>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Uploader</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Modal pour la visualisation -->
        <div id="viewModal" class="modal">
            <div class="modal-content">
                <span class="close">&times;</span>
                <iframe id="pdfViewer" class="pdf-viewer" src=""></iframe>
            </div>
        </div>
        
        <!-- Modal pour la modification -->
        <div id="editModal" class="modal">
            <div class="modal-content p-6">
                <span class="close">&times;</span>
                <h2 class="text-2xl font-bold mb-6">Modifier le document</h2>
                
                <form action="index.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="modifier">
                    <input type="hidden" name="document_id" id="edit_document_id">
                    
                    <div class="mb-4">
                        <label for="edit_document" class="block text-sm font-medium mb-2">Nouveau fichier PDF (optionnel)</label>
                        <input type="file" id="edit_document" name="document" accept=".pdf" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                        <p class="text-sm text-gray-400 mt-1">Laissez vide pour ne modifier que la catégorie. Taille maximum : 10MB</p>
                    </div>
                    
                    <div class="mb-6">
                        <label for="edit_categorie" class="block text-sm font-medium mb-2">Catégorie</label>
                        <select name="categorie" id="edit_categorie" class="w-full px-3 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                            <option value="Général">Général</option>
                            <option value="Procédures">Procédures</option>
                            <option value="Formation">Formation</option>
                            <option value="Règlementation">Règlementation</option>
                            <option value="Rapports">Rapports</option>
                            <option value="Autre">Autre</option>
                        </select>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" id="btnCancelEdit" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">Annuler</button>
                        <button type="submit" class="bg-orange-600 hover:bg-orange-700 text-white px-4 py-2 rounded-md">Modifier</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Liste des documents -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php if(empty($documents)): ?>
            <div class="col-span-full text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-400">Aucun document</h3>
                <p class="mt-1 text-sm text-gray-500">Aucun document n'a été uploadé pour le moment.</p>
            </div>
            <?php else: ?>
            <?php foreach($documents as $document): ?>
            <div class="document-card p-4 cursor-pointer relative" onclick="viewDocument('<?php echo htmlspecialchars($document['nom_fichier']); ?>', '<?php echo htmlspecialchars($document['nom_original']); ?>')">
                <!-- Boutons d'action en haut à droite -->
                <div class="absolute top-2 right-2 flex space-x-1 action-buttons">
                    <?php if($can_upload): ?>
                    <button onclick="event.stopPropagation(); editDocument(<?php echo $document['id']; ?>, '<?php echo htmlspecialchars($document['nom_original']); ?>', '<?php echo htmlspecialchars($document['categorie']); ?>')" class="bg-gray-600 hover:bg-gray-700 text-white text-xs p-1 rounded" title="Modifier">
                        <svg class="w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </button>
                    <?php endif; ?>
                    
                    <?php 
                    $can_delete = false;
                    $grades_delete = ["Lieutenant", "Shérif Adjoint", "Shérif"];
                    if($_SESSION["role"] == "administrateur" || in_array($_SESSION["grade"], $grades_delete)) {
                        $can_delete = true;
                    }
                    ?>
                    
                    <?php if($can_delete): ?>
                    <button onclick="event.stopPropagation(); deleteDocument(<?php echo $document['id']; ?>, '<?php echo htmlspecialchars($document['nom_original']); ?>')" class="bg-red-600 hover:bg-red-700 text-white text-xs p-1 rounded" title="Supprimer">
                        <svg class="w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                    <?php endif; ?>
                </div>
                
                <div class="flex items-center justify-between mb-3">
                    <div class="flex items-center">
                        <svg class="h-8 w-8 text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <span class="text-xs text-gray-400">
                        <?php echo round($document['taille'] / 1024 / 1024, 2); ?> MB
                    </span>
                </div>
                
                <h3 class="font-medium text-white mb-2 truncate" title="<?php echo htmlspecialchars($document['nom_original']); ?>">
                    <?php echo htmlspecialchars($document['nom_original']); ?>
                </h3>
                
                <div class="mb-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                        <?php echo htmlspecialchars($document['categorie']); ?>
                    </span>
                </div>
                
                <div class="text-sm text-gray-400">
                    <p>Uploadé par <?php echo htmlspecialchars($document['agent_prenom'] . ' ' . $document['agent_nom']); ?></p>
                    <p><?php echo date("d/m/Y H:i", strtotime($document['date_upload'])); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Modal d'upload
        const uploadModal = document.getElementById('uploadModal');
        const btnUpload = document.getElementById('btnUpload');
        const btnCancelUpload = document.getElementById('btnCancelUpload');
        const closeUpload = document.querySelector('#uploadModal .close');
        
        if(btnUpload) {
            btnUpload.onclick = function() {
                uploadModal.style.display = "block";
            }
        }
        
        if(btnCancelUpload) {
            btnCancelUpload.onclick = function() {
                uploadModal.style.display = "none";
            }
        }
        
        if(closeUpload) {
            closeUpload.onclick = function() {
                uploadModal.style.display = "none";
            }
        }
        
        // Modal de visualisation
        const viewModal = document.getElementById('viewModal');
        const closeView = document.querySelector('#viewModal .close');
        
        if(closeView) {
            closeView.onclick = function() {
                viewModal.style.display = "none";
            }
        }
        
        // Modal de modification
        const editModal = document.getElementById('editModal');
        const btnCancelEdit = document.getElementById('btnCancelEdit');
        const closeEdit = document.querySelector('#editModal .close');
        
        if(btnCancelEdit) {
            btnCancelEdit.onclick = function() {
                editModal.style.display = "none";
            }
        }
        
        if(closeEdit) {
            closeEdit.onclick = function() {
                editModal.style.display = "none";
            }
        }
        
        // Fermer les modals en cliquant à l'extérieur
        window.onclick = function(event) {
            if (event.target == uploadModal) {
                uploadModal.style.display = "none";
            }
            if (event.target == viewModal) {
                viewModal.style.display = "none";
            }
            if (event.target == editModal) {
                editModal.style.display = "none";
            }
        }
        
        // Fonction pour visualiser un document
        function viewDocument(fileName, originalName) {
            const pdfViewer = document.getElementById('pdfViewer');
            pdfViewer.src = '../../uploads/documents/' + fileName;
            viewModal.style.display = "block";
        }
        
        // Fonction pour modifier un document
        function editDocument(documentId, originalName, categorie) {
            document.getElementById('edit_document_id').value = documentId;
            document.getElementById('edit_categorie').value = categorie;
            editModal.style.display = "block";
        }
        
        // Fonction pour supprimer un document
        function deleteDocument(documentId, originalName) {
            if(confirm('Êtes-vous sûr de vouloir supprimer le document "' + originalName + '" ? Cette action est irréversible.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'index.php';
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'supprimer';
                
                const documentIdInput = document.createElement('input');
                documentIdInput.type = 'hidden';
                documentIdInput.name = 'document_id';
                documentIdInput.value = documentId;
                
                form.appendChild(actionInput);
                form.appendChild(documentIdInput);
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Auto-hide des alertes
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