<?php
if(!isset($_SESSION)) {
    session_start();
}

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../index.php");
    exit;
}

$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));

// Définir le chemin de base du site
$base_url = "/";

// Si nous sommes dans un environnement de développement local, ajuster le chemin de base
if (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false) {
    // Extraire le chemin de base à partir du chemin du script
    $script_path = dirname($_SERVER['SCRIPT_NAME']);
    $base_path_parts = explode('/dashboard', $script_path);
    $base_url = $base_path_parts[0] . '/';
} else {
    // En production, utiliser le domaine principal
    $base_url = "/";
}

function isActive($page, $dir = 'dashboard') {
    global $current_page, $current_dir;
    if ($dir == $current_dir && $page == $current_page) {
        return 'bg-gray-700 text-white';
    } else {
        return 'text-gray-300 hover:bg-gray-700 hover:text-white';
    }
}
?>

<div class="fixed inset-y-0 left-0 w-64 bg-gray-800 shadow-lg z-10">
    <div class="flex items-center justify-center h-16 bg-gray-900 border-b border-gray-700">
        <div class="flex items-center">
            <img class="h-10 w-auto" src="<?php echo $base_url . 'assets/roxwood_police.png'; ?>" alt="Logo">
            <span class="ml-2 text-white font-semibold text-lg">MDT Shérif</span>
        </div>
    </div>
    
    <div class="flex flex-col justify-between h-full">
        <div class="px-2 py-4 overflow-y-auto">
            <div class="mb-6 px-4">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <svg class="h-10 w-10 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium text-white">
                            <?php echo htmlspecialchars(isset($_SESSION["prenom"]) && isset($_SESSION["nom"]) ? $_SESSION["prenom"] . ' ' . $_SESSION["nom"] : ''); ?>
                        </p>
                        <p class="text-xs text-gray-400">
                            <?php echo htmlspecialchars(isset($_SESSION["grade"]) ? $_SESSION["grade"] : ''); ?>
                        </p>
                        <p class="text-xs text-gray-400">
                            <?php echo htmlspecialchars(isset($_SESSION["matricule"]) ? $_SESSION["matricule"] : ''); ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <nav class="space-y-1">
                <a href="<?php echo $base_url . 'dashboard/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    Tableau de bord
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/citoyens/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'citoyens'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    Citoyens
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/rapports/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'rapports'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Rapports
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/plaintes/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'plaintes'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    Plaintes
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/vehicules/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'vehicules'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />
                    </svg>
                    Véhicules
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/armes/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'armes'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                    </svg>
                    Armes
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/casiers/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'casiers'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                    Casiers
                </a>
                
                <a href="<?php echo $base_url . 'dashboard/documents/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'documents'); ?>">
                    <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Documents
                </a>

                <?php if($_SESSION["role"] == "administrateur"): ?>
                <div class="pt-4 pb-2">
                    <div class="px-4">
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Administration</p>
                    </div>
                    
                    <a href="<?php echo $base_url . 'dashboard/admin/agents/index.php'; ?>" class="mt-1 flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'agents'); ?>">
                        <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                        </svg>
                        Gestion des agents
                    </a>
                    
                    <a href="<?php echo $base_url . 'dashboard/admin/logs/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'logs'); ?>">
                        <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        Logs du système
                    </a>
                    
                    <a href="<?php echo $base_url . 'dashboard/admin/statistiques/index.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium rounded-md <?php echo isActive('index.php', 'statistiques'); ?>">
                        <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        Statistiques
                    </a>
                </div>
                <?php endif; ?>
            </nav>
        </div>
        
        <div class="mt-auto px-2 py-4 border-t border-gray-700">
            <a href="<?php echo $base_url . 'logout.php'; ?>" class="flex items-center px-4 py-2 text-sm font-medium text-red-400 hover:text-red-300 rounded-md hover:bg-gray-700">
                <svg class="mr-3 h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                Déconnexion
            </a>
        </div>
    </div>
</div>

<script>
    // Assurer que le bouton de déconnexion est visible
    document.addEventListener('DOMContentLoaded', function() {
        // Vérifier la hauteur de la barre de navigation
        const navbar = document.querySelector('.fixed.inset-y-0.left-0');
        const logoutBtn = navbar.querySelector('.mt-auto');
        
        // S'assurer que la barre de navigation a une hauteur suffisante
        if (navbar) {
            navbar.style.display = 'flex';
            navbar.style.flexDirection = 'column';
            
            const navContent = navbar.querySelector('.flex.flex-col.justify-between');
            if (navContent) {
                navContent.style.height = 'calc(100vh - 64px)';
                navContent.style.display = 'flex';
                navContent.style.flexDirection = 'column';
            }
            
            // S'assurer que le bouton de déconnexion est visible
            if (logoutBtn) {
                logoutBtn.style.display = 'block';
            }
        }
    });
</script> 