<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: /login.php');
    exit;
}

// Inclusion du fichier de connexion à la base de données
require_once '../../config/db.php';

// Initialisation des variables
$search_term = isset($_GET['search']) ? $_GET['search'] : '';
$message = '';
$error = '';
$citoyens = [];

// Recherche de citoyens
if (!empty($search_term)) {
    $stmt = $mysqli->prepare("
        SELECT c.id, c.prenom, c.nom, c.date_naissance, c.telephone, c.photo_identite,
               CASE WHEN ca.id IS NOT NULL THEN 1 ELSE 0 END AS has_casier,
               ca.id AS casier_id
        FROM citoyens c
        LEFT JOIN casiers ca ON c.id = ca.citoyen_id
        WHERE c.prenom LIKE ? OR c.nom LIKE ? OR CONCAT(c.prenom, ' ', c.nom) LIKE ?
        ORDER BY c.nom, c.prenom
    ");
    
    $search_param = "%" . $search_term . "%";
    $stmt->bind_param("sss", $search_param, $search_param, $search_param);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $citoyens[] = $row;
        }
    } else {
        $error = "Aucun citoyen trouvé pour cette recherche.";
    }
}

// Récupérer les derniers casiers créés
$recent_casiers = [];
$stmt = $mysqli->prepare("
    SELECT ca.id, ca.date_creation, c.id AS citoyen_id, c.prenom, c.nom, c.photo_identite,
           (SELECT COUNT(*) FROM contraventions WHERE casier_id = ca.id) AS nb_contraventions
    FROM casiers ca
    JOIN citoyens c ON ca.citoyen_id = c.id
    ORDER BY ca.date_creation DESC
    LIMIT 10
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $recent_casiers[] = $row;
}

// Journalisation de l'accès à la page
if (isset($_SESSION['agent_id'])) {
    // Insérer un log dans la table logs
    $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, date_creation) VALUES (?, ?, ?, NOW())");
    $action = "Accès";
    $description = "Consultation de la page des casiers judiciaires";
    $stmt->bind_param("iss", $_SESSION['agent_id'], $action, $description);
    $stmt->execute();
}

// Fonction pour formater la date de naissance
function formatDateNaissance($date) {
    if (empty($date)) return "Non renseignée";
    return date('d/m/Y', strtotime($date));
}

// Fonction pour obtenir l'âge à partir de la date de naissance
function getAge($date_naissance) {
    if (empty($date_naissance)) return "?";
    $date = new DateTime($date_naissance);
    $now = new DateTime();
    $interval = $now->diff($date);
    return $interval->y;
}

// Fonction pour obtenir les initiales d'une personne
function getInitiales($prenom, $nom) {
    $initiales = "";
    if (!empty($prenom)) $initiales .= strtoupper(substr($prenom, 0, 1));
    if (!empty($nom)) $initiales .= strtoupper(substr($nom, 0, 1));
    return $initiales;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Casiers Judiciaires - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Gestion des Casiers Judiciaires</h1>
        </div>

        <?php if (!empty($message)): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $message; ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $error; ?></p>
            </div>
        <?php endif; ?>

        <!-- Barre de recherche -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <form action="index.php" method="GET" class="flex flex-col md:flex-row gap-4">
                <div class="flex-grow">
                    <label for="search" class="block text-sm font-medium text-gray-300 mb-1">Rechercher un citoyen</label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search_term); ?>" 
                           class="w-full px-4 py-2 border border-gray-600 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 bg-gray-700 text-white" 
                           placeholder="Nom, prénom...">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full md:w-auto px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                        <i class="fas fa-search mr-2"></i>Rechercher
                    </button>
                </div>
            </form>
        </div>

        <!-- Résultats de recherche -->
        <?php if (!empty($search_term) && !empty($citoyens)): ?>
            <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
                <h2 class="text-xl font-semibold text-white mb-4">Résultats de la recherche</h2>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($citoyens as $citoyen): ?>
                        <div class="bg-gray-700 rounded-lg shadow p-4 flex items-start">
                            <?php if (!empty($citoyen['photo_identite'])): ?>
                                <img src="/<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" alt="Photo d'identité" class="w-16 h-16 rounded-full object-cover mr-4">
                            <?php else: ?>
                                <div class="w-16 h-16 rounded-full bg-gray-600 flex items-center justify-center mr-4">
                                    <span class="text-xl font-semibold text-gray-300">
                                        <?php echo getInitiales($citoyen['prenom'], $citoyen['nom']); ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            
                            <div class="flex-grow">
                                <h3 class="text-lg font-semibold text-white">
                                    <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                                </h3>
                                <p class="text-sm text-gray-300">
                                    <i class="fas fa-birthday-cake mr-1"></i> 
                                    <?php echo formatDateNaissance($citoyen['date_naissance']); ?> 
                                    (<?php echo getAge($citoyen['date_naissance']); ?> ans)
                                </p>
                                <?php if (!empty($citoyen['telephone'])): ?>
                                    <p class="text-sm text-gray-300">
                                        <i class="fas fa-phone mr-1"></i> 
                                        <?php echo htmlspecialchars($citoyen['telephone']); ?>
                                    </p>
                                <?php endif; ?>
                                
                                <div class="mt-3">
                                    <?php if ($citoyen['has_casier']): ?>
                                        <a href="details.php?id=<?php echo $citoyen['casier_id']; ?>" class="inline-flex items-center px-3 py-1 bg-blue-600 text-white text-sm font-medium rounded-md hover:bg-blue-700">
                                            <i class="fas fa-folder-open mr-1"></i> Voir le casier
                                        </a>
                                    <?php else: ?>
                                        <a href="creer_casier.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="inline-flex items-center px-3 py-1 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700">
                                            <i class="fas fa-plus-circle mr-1"></i> Créer un casier
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php elseif (!empty($search_term)): ?>
            <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
                <p class="text-gray-300">Aucun résultat trouvé pour "<?php echo htmlspecialchars($search_term); ?>".</p>
            </div>
        <?php endif; ?>

        <!-- Derniers casiers créés -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold text-white mb-4">Derniers casiers judiciaires</h2>
            
            <?php if (empty($recent_casiers)): ?>
                <p class="text-gray-300">Aucun casier judiciaire n'a encore été créé.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-700">
                        <thead class="bg-gray-700">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-300 uppercase tracking-wider">Citoyen</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-300 uppercase tracking-wider">Date de création</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-300 uppercase tracking-wider">Contraventions</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-300 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-gray-800 divide-y divide-gray-700">
                            <?php foreach ($recent_casiers as $casier): ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <?php if (!empty($casier['photo_identite'])): ?>
                                                <img src="/<?php echo htmlspecialchars($casier['photo_identite']); ?>" alt="Photo d'identité" class="w-10 h-10 rounded-full object-cover">
                                            <?php else: ?>
                                                <div class="w-10 h-10 rounded-full bg-gray-600 flex items-center justify-center">
                                                    <span class="text-sm font-semibold text-gray-300">
                                                        <?php echo getInitiales($casier['prenom'], $casier['nom']); ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-white">
                                                    <?php echo htmlspecialchars($casier['prenom'] . ' ' . $casier['nom']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-white">
                                            <?php echo date('d/m/Y à H:i', strtotime($casier['date_creation'])); ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                            <?php echo $casier['nb_contraventions']; ?> contravention(s)
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <a href="details.php?id=<?php echo $casier['id']; ?>" class="text-blue-400 hover:text-blue-300 mr-3">
                                            <i class="fas fa-eye"></i> Voir
                                        </a>
                                        <a href="ajouter_contravention.php?casier_id=<?php echo $casier['id']; ?>" class="text-green-400 hover:text-green-300">
                                            <i class="fas fa-plus-circle"></i> Ajouter contravention
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Mettre le focus sur le champ de recherche au chargement de la page
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('search').focus();
            
            // Gestion des alertes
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