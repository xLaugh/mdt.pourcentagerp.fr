-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Hôte : localhost:3306
-- Généré le : jeu. 30 oct. 2025 à 16:45
-- Version du serveur : 10.11.14-MariaDB-deb11
-- Version de PHP : 8.4.7

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `mdt`
--

-- --------------------------------------------------------

--
-- Structure de la table `agents`
--

CREATE TABLE `agents` (
  `id` int(11) NOT NULL,
  `prenom` varchar(50) NOT NULL,
  `nom` varchar(50) NOT NULL,
  `matricule` varchar(20) NOT NULL,
  `grade` enum('Rookie','Deputy 1','Deputy 2','Deputy 3','Senior Deputy','Sergent 1','Sergent 2','Lieutenant','Shérif Adjoint','Shérif') DEFAULT 'Rookie',
  `role` enum('user','moderateur','administrateur') DEFAULT 'user',
  `mot_de_passe` varchar(255) NOT NULL,
  `date_creation` datetime DEFAULT current_timestamp(),
  `status` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `annonces`
--

CREATE TABLE `annonces` (
  `id` int(11) NOT NULL,
  `titre` varchar(100) NOT NULL,
  `contenu` text NOT NULL,
  `importance` enum('Basse','Moyenne','Haute','Urgente') DEFAULT 'Moyenne',
  `auteur_id` int(11) DEFAULT NULL,
  `date_creation` datetime DEFAULT current_timestamp(),
  `date_expiration` datetime DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `armes`
--

CREATE TABLE `armes` (
  `id` int(11) NOT NULL,
  `arme` varchar(100) NOT NULL,
  `immatriculation` varchar(25) NOT NULL,
  `proprietaire_id` int(11) DEFAULT NULL,
  `date_enregistrement` datetime DEFAULT current_timestamp(),
  `arme_volee` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `casiers`
--

CREATE TABLE `casiers` (
  `id` int(11) NOT NULL,
  `citoyen_id` int(11) NOT NULL,
  `date_creation` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `citoyens`
--

CREATE TABLE `citoyens` (
  `id` int(11) NOT NULL,
  `prenom` varchar(50) NOT NULL,
  `nom` varchar(50) NOT NULL,
  `ethnie` varchar(50) DEFAULT NULL,
  `date_naissance` date DEFAULT NULL,
  `lieu_naissance` varchar(100) DEFAULT NULL,
  `telephone` varchar(20) DEFAULT NULL,
  `travail` varchar(100) DEFAULT NULL,
  `photo_identite` varchar(255) DEFAULT NULL,
  `bracelet_electronique` tinyint(1) DEFAULT 0,
  `driver_licence` tinyint(1) DEFAULT 0,
  `weapon_licence` tinyint(1) DEFAULT 0,
  `date_enregistrement` datetime DEFAULT current_timestamp(),
  `sexe` tinyint(4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contraventions`
--

CREATE TABLE `contraventions` (
  `id` int(11) NOT NULL,
  `casier_id` int(11) NOT NULL,
  `infractions` text NOT NULL,
  `montant_amende` decimal(10,2) DEFAULT 0.00,
  `duree_gav` int(11) DEFAULT 0 COMMENT 'Durée de garde à vue en minutes',
  `demande_avocat` tinyint(1) DEFAULT 0,
  `statut_paiement` tinyint(1) DEFAULT 0 COMMENT '0: non distribué, 1: en attente, 2: payé',
  `notes` text DEFAULT NULL,
  `date_enregistrement` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contravention_agents`
--

CREATE TABLE `contravention_agents` (
  `contravention_id` int(11) NOT NULL,
  `agent_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contravention_armes`
--

CREATE TABLE `contravention_armes` (
  `contravention_id` int(11) NOT NULL,
  `arme_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contravention_photos`
--

CREATE TABLE `contravention_photos` (
  `id` int(11) NOT NULL,
  `contravention_id` int(11) NOT NULL,
  `chemin_photo` varchar(255) NOT NULL,
  `date_ajout` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contravention_rapports`
--

CREATE TABLE `contravention_rapports` (
  `contravention_id` int(11) NOT NULL,
  `rapport_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `contravention_vehicules`
--

CREATE TABLE `contravention_vehicules` (
  `contravention_id` int(11) NOT NULL,
  `vehicule_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `documents`
--

CREATE TABLE `documents` (
  `id` int(11) NOT NULL,
  `nom_original` varchar(255) NOT NULL,
  `nom_fichier` varchar(255) NOT NULL,
  `taille` int(11) NOT NULL,
  `type` varchar(100) NOT NULL,
  `categorie` varchar(100) DEFAULT 'Général',
  `agent_id` int(11) DEFAULT NULL,
  `date_upload` datetime DEFAULT current_timestamp(),
  `date_modification` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `logs`
--

CREATE TABLE `logs` (
  `id` int(11) NOT NULL,
  `agent_id` int(11) DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `date_action` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `plaintes`
--

CREATE TABLE `plaintes` (
  `id` int(11) NOT NULL,
  `titre` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `citoyen_id` int(11) DEFAULT NULL,
  `officier_id` int(11) DEFAULT NULL,
  `status` enum('En cours','Traitée','Classée sans suite') DEFAULT 'En cours',
  `date_creation` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `rapports`
--

CREATE TABLE `rapports` (
  `id` int(11) NOT NULL,
  `titre` varchar(100) NOT NULL,
  `contenu` text NOT NULL,
  `officier_id` int(11) DEFAULT NULL,
  `date_creation` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `rapport_citoyen`
--

CREATE TABLE `rapport_citoyen` (
  `rapport_id` int(11) NOT NULL,
  `citoyen_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `vehicules`
--

CREATE TABLE `vehicules` (
  `id` int(11) NOT NULL,
  `plaque` varchar(20) NOT NULL,
  `modele` varchar(100) NOT NULL,
  `couleur` varchar(50) DEFAULT NULL,
  `date_enregistrement` datetime DEFAULT current_timestamp(),
  `proprietaire_id` int(11) DEFAULT NULL,
  `vehicule_vole` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `agents`
--
ALTER TABLE `agents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `matricule` (`matricule`);

--
-- Index pour la table `annonces`
--
ALTER TABLE `annonces`
  ADD PRIMARY KEY (`id`),
  ADD KEY `auteur_id` (`auteur_id`);

--
-- Index pour la table `armes`
--
ALTER TABLE `armes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `immatriculation` (`immatriculation`),
  ADD KEY `proprietaire_id` (`proprietaire_id`);

--
-- Index pour la table `casiers`
--
ALTER TABLE `casiers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `citoyen_id` (`citoyen_id`);

--
-- Index pour la table `citoyens`
--
ALTER TABLE `citoyens`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `contraventions`
--
ALTER TABLE `contraventions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `casier_id` (`casier_id`);

--
-- Index pour la table `contravention_agents`
--
ALTER TABLE `contravention_agents`
  ADD PRIMARY KEY (`contravention_id`,`agent_id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- Index pour la table `contravention_armes`
--
ALTER TABLE `contravention_armes`
  ADD PRIMARY KEY (`contravention_id`,`arme_id`),
  ADD KEY `arme_id` (`arme_id`);

--
-- Index pour la table `contravention_photos`
--
ALTER TABLE `contravention_photos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `contravention_id` (`contravention_id`);

--
-- Index pour la table `contravention_rapports`
--
ALTER TABLE `contravention_rapports`
  ADD PRIMARY KEY (`contravention_id`,`rapport_id`),
  ADD KEY `rapport_id` (`rapport_id`);

--
-- Index pour la table `contravention_vehicules`
--
ALTER TABLE `contravention_vehicules`
  ADD PRIMARY KEY (`contravention_id`,`vehicule_id`),
  ADD KEY `vehicule_id` (`vehicule_id`);

--
-- Index pour la table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `agent_id` (`agent_id`),
  ADD KEY `categorie` (`categorie`);

--
-- Index pour la table `logs`
--
ALTER TABLE `logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `agent_id` (`agent_id`);

--
-- Index pour la table `plaintes`
--
ALTER TABLE `plaintes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `citoyen_id` (`citoyen_id`),
  ADD KEY `officier_id` (`officier_id`);

--
-- Index pour la table `rapports`
--
ALTER TABLE `rapports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `officier_id` (`officier_id`);

--
-- Index pour la table `rapport_citoyen`
--
ALTER TABLE `rapport_citoyen`
  ADD PRIMARY KEY (`rapport_id`,`citoyen_id`),
  ADD KEY `citoyen_id` (`citoyen_id`);

--
-- Index pour la table `vehicules`
--
ALTER TABLE `vehicules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `plaque` (`plaque`),
  ADD KEY `proprietaire_id` (`proprietaire_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `agents`
--
ALTER TABLE `agents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `annonces`
--
ALTER TABLE `annonces`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `armes`
--
ALTER TABLE `armes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `casiers`
--
ALTER TABLE `casiers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `citoyens`
--
ALTER TABLE `citoyens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `contraventions`
--
ALTER TABLE `contraventions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `contravention_photos`
--
ALTER TABLE `contravention_photos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `documents`
--
ALTER TABLE `documents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `logs`
--
ALTER TABLE `logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `plaintes`
--
ALTER TABLE `plaintes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `rapports`
--
ALTER TABLE `rapports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `vehicules`
--
ALTER TABLE `vehicules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `annonces`
--
ALTER TABLE `annonces`
  ADD CONSTRAINT `annonces_ibfk_1` FOREIGN KEY (`auteur_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `armes`
--
ALTER TABLE `armes`
  ADD CONSTRAINT `armes_ibfk_1` FOREIGN KEY (`proprietaire_id`) REFERENCES `citoyens` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `casiers`
--
ALTER TABLE `casiers`
  ADD CONSTRAINT `casiers_ibfk_1` FOREIGN KEY (`citoyen_id`) REFERENCES `citoyens` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contraventions`
--
ALTER TABLE `contraventions`
  ADD CONSTRAINT `contraventions_ibfk_1` FOREIGN KEY (`casier_id`) REFERENCES `casiers` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contravention_agents`
--
ALTER TABLE `contravention_agents`
  ADD CONSTRAINT `contravention_agents_ibfk_1` FOREIGN KEY (`contravention_id`) REFERENCES `contraventions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `contravention_agents_ibfk_2` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contravention_armes`
--
ALTER TABLE `contravention_armes`
  ADD CONSTRAINT `contravention_armes_ibfk_1` FOREIGN KEY (`contravention_id`) REFERENCES `contraventions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `contravention_armes_ibfk_2` FOREIGN KEY (`arme_id`) REFERENCES `armes` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contravention_photos`
--
ALTER TABLE `contravention_photos`
  ADD CONSTRAINT `contravention_photos_ibfk_1` FOREIGN KEY (`contravention_id`) REFERENCES `contraventions` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contravention_rapports`
--
ALTER TABLE `contravention_rapports`
  ADD CONSTRAINT `contravention_rapports_ibfk_1` FOREIGN KEY (`contravention_id`) REFERENCES `contraventions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `contravention_rapports_ibfk_2` FOREIGN KEY (`rapport_id`) REFERENCES `rapports` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `contravention_vehicules`
--
ALTER TABLE `contravention_vehicules`
  ADD CONSTRAINT `contravention_vehicules_ibfk_1` FOREIGN KEY (`contravention_id`) REFERENCES `contraventions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `contravention_vehicules_ibfk_2` FOREIGN KEY (`vehicule_id`) REFERENCES `vehicules` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `documents_ibfk_1` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `logs`
--
ALTER TABLE `logs`
  ADD CONSTRAINT `logs_ibfk_1` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `plaintes`
--
ALTER TABLE `plaintes`
  ADD CONSTRAINT `plaintes_ibfk_1` FOREIGN KEY (`citoyen_id`) REFERENCES `citoyens` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `plaintes_ibfk_2` FOREIGN KEY (`officier_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `rapports`
--
ALTER TABLE `rapports`
  ADD CONSTRAINT `rapports_ibfk_1` FOREIGN KEY (`officier_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `rapport_citoyen`
--
ALTER TABLE `rapport_citoyen`
  ADD CONSTRAINT `rapport_citoyen_ibfk_1` FOREIGN KEY (`rapport_id`) REFERENCES `rapports` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rapport_citoyen_ibfk_2` FOREIGN KEY (`citoyen_id`) REFERENCES `citoyens` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `vehicules`
--
ALTER TABLE `vehicules`
  ADD CONSTRAINT `vehicules_ibfk_1` FOREIGN KEY (`proprietaire_id`) REFERENCES `citoyens` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
