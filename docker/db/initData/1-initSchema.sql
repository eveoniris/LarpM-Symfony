
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `age`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `age` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bonus` int DEFAULT NULL,
  `enableCreation` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `minimumValue` int NOT NULL DEFAULT '0',
  `immortel` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `annonce`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `annonce` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `creation_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `archive` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `gn_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_annonce_gn1_idx` (`gn_id`),
  CONSTRAINT `FK_F65593E5AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_client`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_client` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `client_id` varchar(40) NOT NULL,
  `secret_hash` varchar(64) NOT NULL,
  `active` tinyint NOT NULL,
  `created_at` datetime NOT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `user_id` int unsigned NOT NULL,
  `gn_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_41B343D55E237E06` (`name`),
  UNIQUE KEY `UNIQ_41B343D519EB6921` (`client_id`),
  KEY `IDX_41B343D5A76ED395` (`user_id`),
  KEY `IDX_41B343D5AFC9C052` (`gn_id`),
  CONSTRAINT `FK_41B343D5A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_41B343D5AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_client_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_client_request` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `purpose` longtext NOT NULL,
  `status` varchar(20) NOT NULL,
  `created_at` datetime NOT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` longtext,
  `requester_id` int unsigned NOT NULL,
  `gn_id` int DEFAULT NULL,
  `decided_by_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_8D0C695CED442CF4` (`requester_id`),
  KEY `IDX_8D0C695CAFC9C052` (`gn_id`),
  KEY `IDX_8D0C695CE26B496B` (`decided_by_id`),
  CONSTRAINT `FK_8D0C695CAFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_8D0C695CE26B496B` FOREIGN KEY (`decided_by_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_8D0C695CED442CF4` FOREIGN KEY (`requester_id`) REFERENCES `user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `appelation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `appelation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `appelation_id` int DEFAULT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `titre` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_territoire_denomination_territoire_denomination1_idx` (`appelation_id`),
  CONSTRAINT `FK_68825BB0F9E65DDB` FOREIGN KEY (`appelation_id`) REFERENCES `appelation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attribute_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `attribute_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `autre_monde`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `autre_monde` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titre` varchar(255) DEFAULT NULL,
  `description` longtext,
  `description_scenariste` longtext,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `background`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `background` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `user_id` int unsigned NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime DEFAULT NULL,
  `update_date` datetime DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `gn_id` int DEFAULT NULL,
  `titre` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_background_groupe1_idx` (`groupe_id`),
  KEY `fk_background_user1_idx` (`user_id`),
  KEY `fk_background_gn1_idx` (`gn_id`),
  CONSTRAINT `FK_BC68B4507A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_BC68B450A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_BC68B450AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `billet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `billet` (
  `id` int NOT NULL AUTO_INCREMENT,
  `createur_id` int unsigned NOT NULL,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `creation_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `gn_id` int NOT NULL,
  `fedegn` tinyint(1) NOT NULL,
  `helloasso_product_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `compte_dans_places` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `fk_billet_user1` (`createur_id`),
  KEY `fk_billet_gn1_idx` (`gn_id`),
  CONSTRAINT `FK_1F034AF673A201E5` FOREIGN KEY (`createur_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_1F034AF6AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `billet_sync`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `billet_sync` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gn_id` int NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `billet_id` int DEFAULT NULL,
  `attendee_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `order_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nom` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price` int DEFAULT NULL,
  `confiance` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `etat` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `raw_data` json DEFAULT NULL,
  `synchronise_le` datetime NOT NULL,
  `valide_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_billet_sync_attendee` (`gn_id`,`attendee_id`),
  KEY `IDX_8DCF2802AFC9C052` (`gn_id`),
  KEY `IDX_8DCF2802A76ED395` (`user_id`),
  KEY `IDX_8DCF280244973C78` (`billet_id`),
  CONSTRAINT `FK_BILLET_SYNC_BILLET` FOREIGN KEY (`billet_id`) REFERENCES `billet` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_BILLET_SYNC_GN` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_BILLET_SYNC_USER` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `billet_tarif`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `billet_tarif` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gn_id` int NOT NULL,
  `billet_id` int NOT NULL,
  `product_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` int DEFAULT NULL,
  `prioritaire` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_billet_tarif` (`gn_id`,`product_id`,`price`),
  KEY `IDX_500E941AAFC9C052` (`gn_id`),
  KEY `IDX_500E941A44973C78` (`billet_id`),
  CONSTRAINT `FK_BILLET_TARIF_BILLET` FOREIGN KEY (`billet_id`) REFERENCES `billet` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_BILLET_TARIF_GN` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `bonus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titre` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `valeur` int DEFAULT NULL,
  `periode` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `application` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `competence_id` int DEFAULT NULL,
  `json_data` json DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_competence_idx` (`competence_id`),
  CONSTRAINT `FK_9F987F7A15761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`),
  CONSTRAINT `bonus_chk_1` CHECK (json_valid(`json_data`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `chronologie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `chronologie` (
  `id` int NOT NULL AUTO_INCREMENT,
  `zone_politique_id` int NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `year` int NOT NULL,
  `month` int DEFAULT NULL,
  `day` int DEFAULT NULL,
  `visibilite` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_chronologie_zone_politique1_idx` (`zone_politique_id`),
  CONSTRAINT `FK_6ECC33A72FE85823` FOREIGN KEY (`zone_politique_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label_masculin` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `label_feminin` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_m` varchar(90) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image_f` varchar(90) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation` tinyint(1) DEFAULT NULL,
  `secrete` tinyint NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classe_competence_family_creation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classe_competence_family_creation` (
  `classe_id` int NOT NULL,
  `competence_family_id` int NOT NULL,
  PRIMARY KEY (`classe_id`,`competence_family_id`),
  KEY `IDX_4FC70A4B8F5EA509` (`classe_id`),
  KEY `IDX_4FC70A4BF7EB2017` (`competence_family_id`),
  CONSTRAINT `FK_4FC70A4B8F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_4FC70A4BF7EB2017` FOREIGN KEY (`competence_family_id`) REFERENCES `competence_family` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classe_competence_family_favorite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classe_competence_family_favorite` (
  `classe_id` int NOT NULL,
  `competence_family_id` int NOT NULL,
  PRIMARY KEY (`classe_id`,`competence_family_id`),
  KEY `IDX_70EC01E68F5EA509` (`classe_id`),
  KEY `IDX_70EC01E6F7EB2017` (`competence_family_id`),
  CONSTRAINT `FK_70EC01E68F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_70EC01E6F7EB2017` FOREIGN KEY (`competence_family_id`) REFERENCES `competence_family` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classe_competence_family_normale`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classe_competence_family_normale` (
  `classe_id` int NOT NULL,
  `competence_family_id` int NOT NULL,
  PRIMARY KEY (`classe_id`,`competence_family_id`),
  KEY `IDX_D65491848F5EA509` (`classe_id`),
  KEY `IDX_D6549184F7EB2017` (`competence_family_id`),
  CONSTRAINT `FK_D65491848F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D6549184F7EB2017` FOREIGN KEY (`competence_family_id`) REFERENCES `competence_family` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `competence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `competence` (
  `id` int NOT NULL AUTO_INCREMENT,
  `competence_family_id` int NOT NULL,
  `level_id` int DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `documentUrl` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `materiel` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `secret` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_competence_niveau_competence1_idx` (`competence_family_id`),
  KEY `fk_competence_niveau_niveau1_idx` (`level_id`),
  CONSTRAINT `FK_94D4687F5FB14BA7` FOREIGN KEY (`level_id`) REFERENCES `level` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_94D4687FF7EB2017` FOREIGN KEY (`competence_family_id`) REFERENCES `competence_family` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `competence_attribute`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `competence_attribute` (
  `competence_id` int NOT NULL AUTO_INCREMENT,
  `attribute_type_id` int NOT NULL,
  `value` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`competence_id`,`attribute_type_id`,`value`),
  KEY `fk_competence_has_attribute_type_attribute_type1_idx` (`attribute_type_id`),
  KEY `fk_competence_has_attribute_type_competence1_idx` (`competence_id`),
  CONSTRAINT `FK_CECF998615761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`),
  CONSTRAINT `FK_CECF99864ED0D557` FOREIGN KEY (`attribute_type_id`) REFERENCES `attribute_type` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `competence_family`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `competence_family` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `conception`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `conception` (
  `id` int NOT NULL AUTO_INCREMENT,
  `simulation` tinyint NOT NULL DEFAULT '0',
  `tirage` smallint DEFAULT NULL,
  `issue` varchar(30) DEFAULT NULL,
  `statut` varchar(20) NOT NULL,
  `anomalies` json NOT NULL,
  `remarque` longtext,
  `heritiers` json NOT NULL,
  `created_at` datetime NOT NULL,
  `decide_at` datetime DEFAULT NULL,
  `gn_id` int NOT NULL,
  `parent1_id` int NOT NULL,
  `parent2_id` int NOT NULL,
  `depouillement_id` int DEFAULT NULL,
  `cree_par_id` int unsigned DEFAULT NULL,
  `decide_par_id` int unsigned DEFAULT NULL,
  `note` longtext,
  `nom_propose` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_6F60FFF4AFC9C052` (`gn_id`),
  KEY `IDX_6F60FFF4861B2665` (`parent1_id`),
  KEY `IDX_6F60FFF494AE898B` (`parent2_id`),
  KEY `IDX_6F60FFF4246EFAD2` (`depouillement_id`),
  KEY `IDX_6F60FFF4FC29C013` (`cree_par_id`),
  KEY `IDX_6F60FFF42E54F2F1` (`decide_par_id`),
  KEY `idx_conception_gn_statut` (`gn_id`,`statut`),
  CONSTRAINT `FK_6F60FFF4246EFAD2` FOREIGN KEY (`depouillement_id`) REFERENCES `depouillement` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_6F60FFF42E54F2F1` FOREIGN KEY (`decide_par_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_6F60FFF4861B2665` FOREIGN KEY (`parent1_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_6F60FFF494AE898B` FOREIGN KEY (`parent2_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_6F60FFF4AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_6F60FFF4FC29C013` FOREIGN KEY (`cree_par_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `connaissance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `connaissance` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `contraintes` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `documentUrl` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau` int NOT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT '0',
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `transmission` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `construction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `construction` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `defense` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `revenu` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cosmogonie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cosmogonie` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titre` varchar(255) DEFAULT NULL,
  `description` longtext,
  `description_scenariste` longtext,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `creature_puissance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `creature_puissance` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(255) NOT NULL,
  `famille` varchar(255) DEFAULT NULL,
  `xp` int NOT NULL DEFAULT '0',
  `notes` longtext,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `culture`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `culture` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description_complete` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `debriefing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `debriefing` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `user_id` int unsigned NOT NULL,
  `gn_id` int DEFAULT NULL,
  `titre` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime DEFAULT NULL,
  `update_date` datetime DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `player_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_debriefing_groupe1_idx` (`groupe_id`),
  KEY `fk_debriefing_user1_idx` (`user_id`),
  KEY `fk_debriefing_gn1_idx` (`gn_id`),
  KEY `IDX_CB81225E99E6F5DF` (`player_id`) USING BTREE,
  CONSTRAINT `FK_CB81225E7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_CB81225E99E6F5DF` FOREIGN KEY (`player_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_CB81225EA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_CB81225EAFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depouillement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depouillement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL,
  `numero` varchar(30) NOT NULL,
  `statut` varchar(20) NOT NULL,
  `simulation` tinyint NOT NULL DEFAULT '0',
  `donnees` json NOT NULL,
  `remarques` longtext,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `validated_at` datetime DEFAULT NULL,
  `gn_id` int NOT NULL,
  `participant_id` int DEFAULT NULL,
  `groupe_gn_id` int DEFAULT NULL,
  `depouilleur_id` int unsigned DEFAULT NULL,
  `validated_by_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_932519C2AFC9C052` (`gn_id`),
  KEY `IDX_932519C29D1C3019` (`participant_id`),
  KEY `IDX_932519C2FA640E02` (`groupe_gn_id`),
  KEY `IDX_932519C2AABF9C97` (`depouilleur_id`),
  KEY `IDX_932519C2C69DE5E5` (`validated_by_id`),
  KEY `idx_depouillement_enveloppe` (`gn_id`,`type`,`numero`),
  KEY `idx_depouillement_statut` (`statut`),
  KEY `idx_depouillement_simulation` (`simulation`),
  CONSTRAINT `FK_932519C29D1C3019` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_932519C2AABF9C97` FOREIGN KEY (`depouilleur_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_932519C2AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_932519C2C69DE5E5` FOREIGN KEY (`validated_by_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_932519C2FA640E02` FOREIGN KEY (`groupe_gn_id`) REFERENCES `groupe_gn` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depouillement_etiquette`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depouillement_etiquette` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nature` varchar(10) NOT NULL,
  `couleur` varchar(10) NOT NULL,
  `numero` int DEFAULT NULL,
  `qualite` varchar(3) DEFAULT NULL,
  `quantite` int NOT NULL DEFAULT '1',
  `situation` varchar(20) NOT NULL,
  `destination` varchar(20) NOT NULL,
  `action_objet` varchar(20) DEFAULT NULL,
  `speciale` tinyint NOT NULL DEFAULT '0',
  `a_prevoir_prochain_opus` tinyint NOT NULL DEFAULT '0',
  `anomalies` json NOT NULL,
  `remarque` longtext,
  `created_at` datetime NOT NULL,
  `depouillement_id` int NOT NULL,
  `item_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_400D9262126F525E` (`item_id`),
  KEY `idx_depouillement_etiquette_depouillement` (`depouillement_id`),
  CONSTRAINT `FK_400D9262126F525E` FOREIGN KEY (`item_id`) REFERENCES `item` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_400D9262246EFAD2` FOREIGN KEY (`depouillement_id`) REFERENCES `depouillement` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depouillement_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depouillement_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action_date` datetime NOT NULL,
  `action_type` varchar(20) NOT NULL,
  `statut_avant` varchar(20) DEFAULT NULL,
  `statut_apres` varchar(20) DEFAULT NULL,
  `data_before` json DEFAULT NULL,
  `data_after` json DEFAULT NULL,
  `motif` longtext,
  `depouillement_id` int NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_58F0C124A76ED395` (`user_id`),
  KEY `idx_depouillement_history_depouillement` (`depouillement_id`),
  CONSTRAINT `FK_58F0C124246EFAD2` FOREIGN KEY (`depouillement_id`) REFERENCES `depouillement` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_58F0C124A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `depouillement_photo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `depouillement_photo` (
  `id` int NOT NULL AUTO_INCREMENT,
  `chemin` varchar(255) NOT NULL,
  `nom_original` varchar(255) NOT NULL,
  `mime_type` varchar(50) NOT NULL,
  `taille` int NOT NULL,
  `televerse_at` datetime NOT NULL,
  `partage` tinyint NOT NULL DEFAULT '0',
  `depouillement_id` int NOT NULL,
  `televerse_par_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_C7E67B6D48179CB9` (`televerse_par_id`),
  KEY `idx_depouillement_photo_depouillement` (`depouillement_id`),
  CONSTRAINT `FK_C7E67B6D246EFAD2` FOREIGN KEY (`depouillement_id`) REFERENCES `depouillement` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_C7E67B6D48179CB9` FOREIGN KEY (`televerse_par_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `discord_guild`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discord_guild` (
  `id` int NOT NULL AUTO_INCREMENT,
  `guild_id` varchar(32) NOT NULL,
  `nom` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_7539ABA85F2131EF` (`guild_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `discord_role_mapping`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discord_role_mapping` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` varchar(30) NOT NULL,
  `role_id` varchar(32) NOT NULL,
  `numero` int DEFAULT NULL,
  `category_id` varchar(32) DEFAULT NULL,
  `channel_id` varchar(32) DEFAULT NULL,
  `guild_id` int NOT NULL,
  `secondary_group_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_discord_mapping_guild_groupe` (`guild_id`,`secondary_group_id`),
  KEY `IDX_F466EE605F2131EF` (`guild_id`),
  KEY `IDX_F466EE6065F50501` (`secondary_group_id`),
  CONSTRAINT `FK_DRM_GROUP` FOREIGN KEY (`secondary_group_id`) REFERENCES `secondary_group` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_DRM_GUILD` FOREIGN KEY (`guild_id`) REFERENCES `discord_guild` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doctrine_migration_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `doctrine_migration_versions` (
  `version` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `execution_time` int DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `document` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `code` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `titre` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cryptage` tinyint(1) NOT NULL,
  `statut` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auteur` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime DEFAULT NULL,
  `update_date` datetime DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `impression` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_document_user1_idx` (`user_id`),
  CONSTRAINT `FK_D8698A76A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_has_langue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_has_langue` (
  `document_id` int NOT NULL,
  `langue_id` int NOT NULL,
  PRIMARY KEY (`document_id`,`langue_id`),
  KEY `IDX_1EB6C943C33F7837` (`document_id`),
  KEY `IDX_1EB6C9432AADBACD` (`langue_id`),
  CONSTRAINT `FK_1EB6C9432AADBACD` FOREIGN KEY (`langue_id`) REFERENCES `langue` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_1EB6C943C33F7837` FOREIGN KEY (`document_id`) REFERENCES `document` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `domaine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `domaine` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enveloppe_ligne`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `enveloppe_ligne` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nature` varchar(30) NOT NULL,
  `libelle` varchar(255) NOT NULL,
  `quantite` smallint NOT NULL DEFAULT '1',
  `numero_objet` int DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `personnage_id` int NOT NULL,
  `gn_id` int NOT NULL,
  `depouillement_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_D89966DE5E315342` (`personnage_id`),
  KEY `IDX_D89966DEAFC9C052` (`gn_id`),
  KEY `IDX_D89966DE246EFAD2` (`depouillement_id`),
  KEY `idx_enveloppe_ligne_personnage_gn` (`personnage_id`,`gn_id`),
  CONSTRAINT `FK_D89966DE246EFAD2` FOREIGN KEY (`depouillement_id`) REFERENCES `depouillement` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_D89966DE5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_D89966DEAFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `espece`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `espece` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `secret` tinyint(1) NOT NULL,
  `description_secrete` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `energie_vitale` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `espece_bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `espece_bonus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `creation_date` datetime NOT NULL,
  `status` varchar(32) NOT NULL,
  `espece_id` int NOT NULL,
  `bonus_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_espece_bonus_bonus_idx` (`bonus_id`),
  KEY `fk_espece_bonus_espece_idx` (`espece_id`),
  CONSTRAINT `FK_6FD15EA92D191E7A` FOREIGN KEY (`espece_id`) REFERENCES `espece` (`id`),
  CONSTRAINT `FK_6FD15EA969545666` FOREIGN KEY (`bonus_id`) REFERENCES `bonus` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `espece_personnage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `espece_personnage` (
  `espece_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  PRIMARY KEY (`espece_id`,`personnage_id`),
  KEY `IDX_D7C6D24D2D191E7A` (`espece_id`),
  KEY `IDX_D7C6D24D5E315342` (`personnage_id`),
  CONSTRAINT `FK_D7C6D24D2D191E7A` FOREIGN KEY (`espece_id`) REFERENCES `espece` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_D7C6D24D5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `etat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `etat` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `etat_civil`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `etat_civil` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prenom` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prenom_usage` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `telephone` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_naissance` datetime DEFAULT NULL,
  `probleme_medicaux` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `personne_a_prevenir` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel_pap` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fedegn` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `evenement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `evenement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `text` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_creation` datetime NOT NULL,
  `date_update` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `experience_gain`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `experience_gain` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `explanation` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `operation_date` datetime NOT NULL,
  `xp_gain` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_experience_gain_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_8485E21D5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `experience_usage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `experience_usage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `competence_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  `operation_date` datetime NOT NULL,
  `xp_use` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_experience_usage_competence1_idx` (`competence_id`),
  KEY `IDX_B3B922665E315342` (`personnage_id`),
  KEY `fk_experience_usage_personnage1_idx` (`competence_id`),
  CONSTRAINT `FK_B3B9226615761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B3B922665E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fiche_retour_groupe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fiche_retour_groupe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `submitted_at` datetime DEFAULT NULL,
  `pieces_argent` int NOT NULL,
  `pieces_or` int NOT NULL,
  `nb_ingredients` int NOT NULL,
  `nb_potions` int NOT NULL,
  `armement` int NOT NULL,
  `chevaux` int NOT NULL,
  `fruits_legumes` int NOT NULL,
  `matieres_simples` int NOT NULL,
  `sel` int NOT NULL,
  `betail` int NOT NULL,
  `coton` int NOT NULL,
  `gemmes` int NOT NULL,
  `moutons` int NOT NULL,
  `soie` int NOT NULL,
  `bois` int NOT NULL,
  `esclaves` int NOT NULL,
  `ivoire` int NOT NULL,
  `pierre` int NOT NULL,
  `teinture` int NOT NULL,
  `cereales` int NOT NULL,
  `fourrures` int NOT NULL,
  `matieres_precieux` int NOT NULL,
  `poisson` int NOT NULL,
  `vin` int NOT NULL,
  `commentaire` longtext,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `groupe_gn_id` int NOT NULL,
  `created_by_id` int unsigned DEFAULT NULL,
  `updated_by_id` int unsigned DEFAULT NULL,
  `discr` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fiche_retour_groupe_gn` (`groupe_gn_id`),
  KEY `IDX_69721A4CB03A8386` (`created_by_id`),
  KEY `IDX_69721A4C896DBBDE` (`updated_by_id`),
  CONSTRAINT `FK_69721A4C896DBBDE` FOREIGN KEY (`updated_by_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_69721A4CB03A8386` FOREIGN KEY (`created_by_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_69721A4CFA640E02` FOREIGN KEY (`groupe_gn_id`) REFERENCES `groupe_gn` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fiche_retour_groupe_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `fiche_retour_groupe_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action_date` datetime NOT NULL,
  `action_type` varchar(20) NOT NULL,
  `import_file_path` varchar(512) DEFAULT NULL,
  `import_original_filename` varchar(255) DEFAULT NULL,
  `data_before` json DEFAULT NULL,
  `data_after` json NOT NULL,
  `motif_type` varchar(20) DEFAULT NULL,
  `motif` longtext,
  `fiche_retour_groupe_id` int NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fiche_history_fiche` (`fiche_retour_groupe_id`),
  KEY `idx_fiche_history_user` (`user_id`),
  CONSTRAINT `FK_3CA63CE211E75B36` FOREIGN KEY (`fiche_retour_groupe_id`) REFERENCES `fiche_retour_groupe` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_3CA63CE2A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `formulaire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `formulaire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `frise_age`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `frise_age` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(255) NOT NULL,
  `periode` varchar(255) DEFAULT NULL,
  `ordre` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `frise_entree`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `frise_entree` (
  `id` int NOT NULL AUTO_INCREMENT,
  `age_id` int NOT NULL,
  `titre` varchar(255) NOT NULL,
  `notes` longtext,
  `ordre` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `IDX_5BFFD59BCC80CD12` (`age_id`),
  CONSTRAINT `FK_FRISE_ENTREE_AGE` FOREIGN KEY (`age_id`) REFERENCES `frise_age` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `genre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `genre` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gn`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `gn` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `xp_creation` int DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `date_debut` datetime DEFAULT NULL,
  `date_fin` datetime DEFAULT NULL,
  `date_installation_joueur` datetime DEFAULT NULL,
  `adresse` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `actif` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `billetterie` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `conditions_inscription` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `date_jeu` int DEFAULT NULL,
  `substitution_active` tinyint(1) NOT NULL DEFAULT '0',
  `substitution_description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `helloasso_event_id` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `places_par_groupe` int NOT NULL DEFAULT '12',
  `date_verrouillage` datetime DEFAULT NULL,
  `date_temps_jeu_debut` datetime DEFAULT NULL,
  `date_temps_jeu_fin` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gn_timeline_step`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `gn_timeline_step` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `gn_id` int NOT NULL,
  `libelle` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `date_prevue` datetime DEFAULT NULL,
  `visibilite` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `auto` tinyint NOT NULL DEFAULT '0',
  `statut` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'a_faire',
  `executed_at` datetime DEFAULT NULL,
  `resultat` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `xp` int DEFAULT NULL,
  `annees` int DEFAULT NULL,
  `age_mort` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_BB145191AFC9C052` (`gn_id`),
  KEY `idx_gn_timeline_step_date` (`date_prevue`),
  CONSTRAINT `FK_GN_TIMELINE_STEP_GN` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `scenariste_id` int unsigned DEFAULT NULL,
  `responsable_id` int unsigned DEFAULT NULL,
  `nom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `numero` int NOT NULL,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jeu_maritime` tinyint(1) DEFAULT NULL,
  `jeu_strategique` tinyint(1) DEFAULT NULL,
  `pj` tinyint(1) DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `materiel` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `lock` tinyint(1) NOT NULL,
  `territoire_id` int DEFAULT NULL,
  `richesse` int DEFAULT NULL,
  `discord` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description_membres` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `lock_strict` tinyint NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `fk_groupe_users1_idx` (`scenariste_id`),
  KEY `fk_groupe_user2_idx` (`responsable_id`),
  KEY `fk_groupe_territoire1_idx` (`territoire_id`),
  CONSTRAINT `FK_4B98C211674CEC6` FOREIGN KEY (`scenariste_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_4B98C2153C59D72` FOREIGN KEY (`responsable_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_4B98C21D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_allie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_allie` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `groupe_allie_id` int NOT NULL,
  `groupe_accepted` tinyint(1) NOT NULL,
  `groupe_allie_accepted` tinyint(1) NOT NULL,
  `message` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_allie` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_allie_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_allie_groupe2_idx` (`groupe_allie_id`),
  CONSTRAINT `FK_8E0758767A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8E075876DA3B93A3` FOREIGN KEY (`groupe_allie_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_bonus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `bonus_id` int NOT NULL,
  `creation_date` datetime NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_bonus_idx` (`bonus_id`),
  KEY `fk_groupe_idx` (`groupe_id`),
  CONSTRAINT `FK_CA35B12A69545666` FOREIGN KEY (`bonus_id`) REFERENCES `bonus` (`id`),
  CONSTRAINT `FK_CA35B12A7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_classe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_classe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `classe_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_classe_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_classe_classe1_idx` (`classe_id`),
  CONSTRAINT `FK_E4B943AC7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_E4B943AC8F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_enemy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_enemy` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `groupe_enemy_id` int NOT NULL,
  `groupe_peace` tinyint(1) NOT NULL,
  `groupe_enemy_peace` tinyint(1) NOT NULL,
  `message` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_enemy` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_enemy_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_enemy_groupe2_idx` (`groupe_enemy_id`),
  CONSTRAINT `FK_AE3294F91AE935F` FOREIGN KEY (`groupe_enemy_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_AE3294F97A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_gn`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_gn` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int NOT NULL,
  `gn_id` int NOT NULL,
  `responsable_id` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `free` tinyint(1) NOT NULL,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jeu_maritime` tinyint(1) DEFAULT NULL,
  `jeu_strategique` tinyint(1) DEFAULT NULL,
  `place_available` int DEFAULT NULL,
  `agents` int NOT NULL,
  `bateaux` int NOT NULL,
  `sieges` int NOT NULL,
  `initiative` int NOT NULL,
  `suzerin_id` int DEFAULT NULL,
  `connetable_id` int DEFAULT NULL,
  `intendant_id` int DEFAULT NULL,
  `navigateur_id` int DEFAULT NULL,
  `camarilla_id` int DEFAULT NULL,
  `bateaux_localisation` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `diplomate_id` int DEFAULT NULL,
  `places_max` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_gn_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_gn_gn1_idx` (`gn_id`),
  KEY `fk_groupe_gn_participant1_idx` (`responsable_id`),
  KEY `IDX_413F11C30EF1B89` (`suzerin_id`),
  KEY `IDX_413F11CB42EB948` (`connetable_id`),
  KEY `IDX_413F11C7B52884` (`intendant_id`),
  KEY `IDX_413F11C7EAA3A12` (`navigateur_id`),
  KEY `IDX_413F11C13776DBA` (`camarilla_id`),
  KEY `IDX_413F11C8EAED05C` (`diplomate_id`),
  CONSTRAINT `FK_413F11C13776DBA` FOREIGN KEY (`camarilla_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_413F11C30EF1B89` FOREIGN KEY (`suzerin_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_413F11C53C59D72` FOREIGN KEY (`responsable_id`) REFERENCES `participant` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_413F11C7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_413F11C7B52884` FOREIGN KEY (`intendant_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_413F11C7EAA3A12` FOREIGN KEY (`navigateur_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_413F11C8EAED05C` FOREIGN KEY (`diplomate_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_413F11CAFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_413F11CB42EB948` FOREIGN KEY (`connetable_id`) REFERENCES `personnage` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_gn_demande`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_gn_demande` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime DEFAULT NULL,
  `type` varchar(20) NOT NULL,
  `message` longtext,
  `participant_id` int NOT NULL,
  `groupe_gn_id` int NOT NULL,
  `discr` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_groupe_gn_demande` (`participant_id`,`groupe_gn_id`),
  KEY `fk_groupe_gn_demande_participant1_idx` (`participant_id`),
  KEY `fk_groupe_gn_demande_groupe_gn1_idx` (`groupe_gn_id`),
  CONSTRAINT `FK_CB03F5249D1C3019` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`),
  CONSTRAINT `FK_CB03F524FA640E02` FOREIGN KEY (`groupe_gn_id`) REFERENCES `groupe_gn` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_gn_ordre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_gn_ordre` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ordre` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `extra` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `groupe_gn_id` int NOT NULL,
  `cible_id` int NOT NULL,
  `discr` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_BDA495F5FA640E02` (`groupe_gn_id`),
  KEY `IDX_BDA495F5A96E5E09` (`cible_id`),
  CONSTRAINT `FK_BDA495F5A96E5E09` FOREIGN KEY (`cible_id`) REFERENCES `territoire` (`id`),
  CONSTRAINT `FK_BDA495F5FA640E02` FOREIGN KEY (`groupe_gn_id`) REFERENCES `groupe_gn` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_has_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_has_document` (
  `groupe_id` int NOT NULL,
  `Document_id` int NOT NULL,
  PRIMARY KEY (`groupe_id`,`Document_id`),
  KEY `IDX_B55C42867A45358C` (`groupe_id`),
  KEY `IDX_B55C4286C33F7837` (`Document_id`),
  CONSTRAINT `FK_B55C428645A3F7E0` FOREIGN KEY (`Document_id`) REFERENCES `document` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B55C42867A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_has_ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_has_ingredient` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int DEFAULT NULL,
  `ingredient_id` int DEFAULT NULL,
  `quantite` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_has_ingredient_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_has_ingredient_ingredient1_idx` (`ingredient_id`),
  CONSTRAINT `FK_EAACBE7A7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_EAACBE7A933FE08C` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredient` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_has_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_has_item` (
  `groupe_id` int NOT NULL,
  `item_id` int NOT NULL,
  PRIMARY KEY (`groupe_id`,`item_id`),
  KEY `IDX_D3E5F5317A45358C` (`groupe_id`),
  KEY `IDX_D3E5F531126F525E` (`item_id`),
  CONSTRAINT `FK_D3E5F5317A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_has_ressource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_has_ressource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int DEFAULT NULL,
  `ressource_id` int DEFAULT NULL,
  `quantite` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_groupe_has_ressource_groupe1_idx` (`groupe_id`),
  KEY `fk_groupe_has_ressource_ressource1_idx` (`ressource_id`),
  CONSTRAINT `FK_2E4F82907A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_2E4F8290FC6CD52A` FOREIGN KEY (`ressource_id`) REFERENCES `ressource` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `groupe_langue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `groupe_langue` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `couleur` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_F86989B4EA750E8` (`label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `heroisme_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `heroisme_history` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int DEFAULT NULL,
  `date` datetime NOT NULL,
  `heroisme` int NOT NULL,
  `explication` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_heroisme_history_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_23D4BD695E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ingredient` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau` int NOT NULL,
  `dose` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inter_jeu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inter_jeu` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nom` varchar(255) NOT NULL,
  `annee_jeu` int NOT NULL,
  `date_reel` date NOT NULL,
  `etat` varchar(50) NOT NULL,
  `information_complementaire` longtext,
  `discr` varchar(255) NOT NULL,
  `chronologie_generee` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inter_jeu_orga`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inter_jeu_orga` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `inter_jeu_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `valide_par_id` int unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_inter_jeu_orga` (`inter_jeu_id`,`user_id`),
  KEY `IDX_38D682F236E5BFF` (`inter_jeu_id`),
  KEY `IDX_38D682FA76ED395` (`user_id`),
  KEY `IDX_38D682F6AF12ED9` (`valide_par_id`),
  CONSTRAINT `FK_38D682F236E5BFF` FOREIGN KEY (`inter_jeu_id`) REFERENCES `inter_jeu` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_38D682F6AF12ED9` FOREIGN KEY (`valide_par_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_38D682FA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inter_jeu_personnage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inter_jeu_personnage` (
  `inter_jeu_id` int unsigned NOT NULL,
  `personnage_id` int NOT NULL,
  `statut` varchar(20) NOT NULL DEFAULT 'inscrit',
  `statut_propose` varchar(20) DEFAULT NULL,
  `propose_par_id` int unsigned DEFAULT NULL,
  `ajout_propose` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`inter_jeu_id`,`personnage_id`),
  KEY `IDX_73398035236E5BFF` (`inter_jeu_id`),
  KEY `IDX_733980355E315342` (`personnage_id`),
  KEY `IDX_73398035168A12A2` (`propose_par_id`),
  CONSTRAINT `FK_73398035168A12A2` FOREIGN KEY (`propose_par_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_73398035236E5BFF` FOREIGN KEY (`inter_jeu_id`) REFERENCES `inter_jeu` (`id`),
  CONSTRAINT `FK_733980355E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `titre` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `resolution` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `date_creation` datetime NOT NULL,
  `date_update` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `state` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_user1_idx` (`user_id`),
  CONSTRAINT `FK_688D271A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_document` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int NOT NULL,
  `document_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_document_intrigue1_idx` (`intrigue_id`),
  KEY `fk_intrigue_has_document_document1_idx` (`document_id`),
  CONSTRAINT `FK_928B02196AB21CC3` FOREIGN KEY (`document_id`) REFERENCES `document` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_evenement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_evenement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int DEFAULT NULL,
  `evenement_id` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_evenement_evenement1_idx` (`evenement_id`),
  KEY `fk_intrigue_has_evenement_intrigue1_idx` (`intrigue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_groupe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_groupe` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int DEFAULT NULL,
  `groupe_id` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_groupe_groupe1_idx` (`groupe_id`),
  KEY `fk_intrigue_has_groupe_intrigue1_idx` (`intrigue_id`),
  CONSTRAINT `FK_347A12557A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_groupe_secondaire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_groupe_secondaire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int NOT NULL,
  `secondary_group_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_groupe_secondaire_intrigue1_idx` (`intrigue_id`),
  KEY `fk_intrigue_has_groupe_secondaire_secondary_group1_idx` (`secondary_group_id`),
  CONSTRAINT `FK_5C689C9865F50501` FOREIGN KEY (`secondary_group_id`) REFERENCES `secondary_group` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_lieu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_lieu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int NOT NULL,
  `lieu_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_lieu_intrigue1_idx` (`intrigue_id`),
  KEY `fk_intrigue_has_lieu_lieu1_idx` (`lieu_id`),
  CONSTRAINT `FK_928B02196AB213CC` FOREIGN KEY (`lieu_id`) REFERENCES `lieu` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_modification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_modification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int NOT NULL,
  `user_id` int unsigned NOT NULL,
  `date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_modification_intrigue1_idx` (`intrigue_id`),
  KEY `fk_intrigue_has_modification_user1_idx` (`user_id`),
  CONSTRAINT `FK_5172570CA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intrigue_has_objectif`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `intrigue_has_objectif` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intrigue_id` int NOT NULL,
  `objectif_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_intrigue_has_objectif_objectif1_idx` (`objectif_id`),
  KEY `fk_intrigue_has_objectif_intrigue1_idx` (`intrigue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ip_bloquee`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ip_bloquee` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `created_by_id` int unsigned DEFAULT NULL,
  `cidr` varchar(49) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `motif` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ip_bloquee_cidr` (`cidr`),
  KEY `IDX_IP_BLOQUEE_CREATED_BY` (`created_by_id`),
  KEY `idx_ip_bloquee_expires` (`expires_at`),
  CONSTRAINT `FK_IP_BLOQUEE_CREATED_BY` FOREIGN KEY (`created_by_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `item` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `quality_id` int NOT NULL,
  `statut_id` int DEFAULT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `numero` int NOT NULL,
  `identification` varchar(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `special` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `couleur` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_creation` datetime NOT NULL,
  `date_update` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `objet_id` int NOT NULL,
  `quantite` int NOT NULL,
  `description_secrete` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_scenariste` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `fk_item_statut1_idx` (`statut_id`),
  KEY `fk_item_qualite1_idx` (`quality_id`),
  KEY `fk_item_objet1_idx` (`objet_id`),
  CONSTRAINT `FK_1F1B251EBCFC6D57` FOREIGN KEY (`quality_id`) REFERENCES `quality` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_1F1B251EF520CF5A` FOREIGN KEY (`objet_id`) REFERENCES `objet` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_1F1B251EF6203804` FOREIGN KEY (`statut_id`) REFERENCES `statut` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `langue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `langue` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `diffusion` int DEFAULT NULL,
  `groupe_langue_id` int NOT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT '0',
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `condition_apprentissage` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `groupe_langue_id_idx` (`groupe_langue_id`),
  CONSTRAINT `FK_9357758E7A3969FA` FOREIGN KEY (`groupe_langue_id`) REFERENCES `groupe_langue` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `level`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `level` (
  `id` int NOT NULL AUTO_INCREMENT,
  `index` int NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cout` int DEFAULT NULL,
  `cout_favori` int DEFAULT NULL,
  `cout_meconu` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_9AEACC134F2FFF1C` (`index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lieu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lieu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lieu_has_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lieu_has_document` (
  `document_id` int NOT NULL,
  `lieu_id` int NOT NULL,
  PRIMARY KEY (`lieu_id`,`document_id`),
  KEY `IDX_487D3F92C33F7837` (`document_id`),
  KEY `IDX_487D3F926AB213CC` (`lieu_id`),
  CONSTRAINT `FK_487D3F926AB213CC` FOREIGN KEY (`lieu_id`) REFERENCES `lieu` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_487D3F92C33F7837` FOREIGN KEY (`document_id`) REFERENCES `document` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lignees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lignees` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `localisation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `localisation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `precision` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `log_action`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_action` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `data` json DEFAULT NULL,
  `date` datetime NOT NULL,
  `type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_5236DF30A76ED395` (`user_id`),
  CONSTRAINT `FK_5236DF30A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `login_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_history` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `identifier` varchar(180) DEFAULT NULL,
  `date` datetime NOT NULL,
  `success` tinyint NOT NULL,
  `method` varchar(20) NOT NULL,
  `failure_reason` varchar(100) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `ip_anonymized` tinyint NOT NULL DEFAULT '0',
  `user_agent` varchar(512) DEFAULT NULL,
  `fingerprint` varchar(64) DEFAULT NULL,
  `user_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_37976E36A76ED395` (`user_id`),
  KEY `idx_login_history_user_date` (`user_id`,`date`),
  KEY `idx_login_history_ip_date` (`ip`,`date`),
  KEY `idx_login_history_date` (`date`),
  CONSTRAINT `FK_37976E36A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `loi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loi` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `membre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `membre` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `secondary_group_id` int NOT NULL,
  `secret` tinyint(1) DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `private` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_groupe_secondaire_personnage1_idx` (`personnage_id`),
  KEY `fk_personnage_groupe_secondaire_secondary_group1_idx` (`secondary_group_id`),
  CONSTRAINT `FK_F6B4FB295E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_F6B4FB2965F50501` FOREIGN KEY (`secondary_group_id`) REFERENCES `secondary_group` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `merveille`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `merveille` (
  `id` int NOT NULL AUTO_INCREMENT,
  `territoire_id` int DEFAULT NULL,
  `bonus_id` int DEFAULT NULL,
  `nom` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_scenariste` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_cartographe` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `statut` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_creation` date DEFAULT NULL,
  `date_destruction` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_D70330D0D0F97A8` (`territoire_id`),
  KEY `IDX_D70330D069545666` (`bonus_id`),
  CONSTRAINT `FK_D70330D069545666` FOREIGN KEY (`bonus_id`) REFERENCES `bonus` (`id`),
  CONSTRAINT `FK_D70330D0D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `message` (
  `id` int NOT NULL AUTO_INCREMENT,
  `auteur` int unsigned DEFAULT NULL,
  `destinataire` int unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `creation_date` datetime DEFAULT NULL,
  `update_date` datetime DEFAULT NULL,
  `lu` tinyint(1) DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `archived` tinyint NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_message_user1_idx` (`auteur`),
  KEY `fk_message_user2_idx` (`destinataire`),
  CONSTRAINT `FK_B6BD307F55AB140` FOREIGN KEY (`auteur`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B6BD307FFEA9FF92` FOREIGN KEY (`destinataire`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `messenger_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `messenger_messages` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `headers` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  `available_at` datetime NOT NULL,
  `delivered_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750` (`queue_name`,`available_at`,`delivered_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `monnaie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `monnaie` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` datetime DEFAULT NULL,
  `url` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_BF5476CAA76ED395` (`user_id`),
  CONSTRAINT `FK_BF5476CAA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `objectif`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `objectif` (
  `id` int NOT NULL AUTO_INCREMENT,
  `text` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_creation` datetime NOT NULL,
  `date_update` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `objet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `objet` (
  `id` int NOT NULL AUTO_INCREMENT,
  `etat_id` int DEFAULT NULL,
  `proprietaire_id` int DEFAULT NULL,
  `responsable_id` int unsigned DEFAULT NULL,
  `photo_id` int DEFAULT NULL,
  `rangement_id` int NOT NULL,
  `numero` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nombre` int DEFAULT NULL,
  `cout` double DEFAULT NULL,
  `budget` double DEFAULT NULL,
  `investissement` tinyint(1) DEFAULT NULL,
  `creation_date` datetime DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_objet_etat1_idx` (`etat_id`),
  KEY `fk_objet_possesseur1_idx` (`proprietaire_id`),
  KEY `fk_objet_users1_idx` (`responsable_id`),
  KEY `fk_objet_photo1_idx` (`photo_id`),
  KEY `fk_objet_rangement1_idx` (`rangement_id`),
  CONSTRAINT `FK_46CD4C3853C59D72` FOREIGN KEY (`responsable_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_46CD4C3876C50E4A` FOREIGN KEY (`proprietaire_id`) REFERENCES `proprietaire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_46CD4C387E9E4C8C` FOREIGN KEY (`photo_id`) REFERENCES `photo` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `FK_46CD4C38A4DEB784` FOREIGN KEY (`rangement_id`) REFERENCES `rangement` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_46CD4C38D5E86FF` FOREIGN KEY (`etat_id`) REFERENCES `etat` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `objet_carac`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `objet_carac` (
  `id` int NOT NULL AUTO_INCREMENT,
  `objet_id` int NOT NULL,
  `taille` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `poid` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `couleur` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_objet_carac_objet1_idx` (`objet_id`),
  CONSTRAINT `FK_6B20A761F520CF5A` FOREIGN KEY (`objet_id`) REFERENCES `objet` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `objet_tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `objet_tag` (
  `objet_id` int NOT NULL,
  `tag_id` int NOT NULL,
  PRIMARY KEY (`objet_id`,`tag_id`),
  KEY `IDX_E3164735F520CF5A` (`objet_id`),
  KEY `IDX_E3164735BAD26311` (`tag_id`),
  CONSTRAINT `FK_E3164735BAD26311` FOREIGN KEY (`tag_id`) REFERENCES `tag` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_E3164735F520CF5A` FOREIGN KEY (`objet_id`) REFERENCES `objet` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `origine_bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `origine_bonus` (
  `bonus_id` int NOT NULL,
  `territoire_id` int NOT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `status` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_bonus_idx` (`bonus_id`),
  KEY `fk_territoire_idx` (`territoire_id`),
  CONSTRAINT `FK_BE69354769545666` FOREIGN KEY (`bonus_id`) REFERENCES `bonus` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `participant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `participant` (
  `id` int NOT NULL AUTO_INCREMENT,
  `gn_id` int NOT NULL,
  `user_id` int unsigned NOT NULL,
  `subscription_date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `personnage_secondaire_id` int DEFAULT NULL,
  `personnage_id` int DEFAULT NULL,
  `billet_id` int DEFAULT NULL,
  `billet_date` datetime DEFAULT NULL,
  `groupe_gn_id` int DEFAULT NULL,
  `valide_ci_le` datetime DEFAULT NULL,
  `couchage` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `special` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `carte_alchi_dans_enveloppe` tinyint DEFAULT NULL,
  `enveloppe_precedent_gn` tinyint DEFAULT NULL,
  `personnage_releve_id` int DEFAULT NULL,
  `personnage_substitution_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_D79F6B11AFC9C052` (`gn_id`),
  KEY `IDX_D79F6B11A76ED395` (`user_id`),
  KEY `IDX_D79F6B11E6917FB3` (`personnage_secondaire_id`),
  KEY `IDX_D79F6B115E315342` (`personnage_id`),
  KEY `IDX_D79F6B1144973C78` (`billet_id`),
  KEY `IDX_D79F6B11FA640E02` (`groupe_gn_id`),
  KEY `IDX_D79F6B11660B42E6` (`personnage_releve_id`),
  KEY `IDX_D79F6B1176631E29` (`personnage_substitution_id`),
  CONSTRAINT `FK_D79F6B1144973C78` FOREIGN KEY (`billet_id`) REFERENCES `billet` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D79F6B115E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D79F6B11660B42E6` FOREIGN KEY (`personnage_releve_id`) REFERENCES `personnage` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_D79F6B1176631E29` FOREIGN KEY (`personnage_substitution_id`) REFERENCES `personnage` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_D79F6B11A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D79F6B11AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D79F6B11E6917FB3` FOREIGN KEY (`personnage_secondaire_id`) REFERENCES `personnage_secondaire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D79F6B11FA640E02` FOREIGN KEY (`groupe_gn_id`) REFERENCES `groupe_gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `participant_has_restauration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `participant_has_restauration` (
  `id` int NOT NULL AUTO_INCREMENT,
  `participant_id` int NOT NULL,
  `restauration_id` int NOT NULL,
  `date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_participant_has_restauration_participant1_idx` (`participant_id`),
  KEY `fk_participant_has_restauration_restauration1_idx` (`restauration_id`),
  CONSTRAINT `FK_D2F2C8B47C6CB929` FOREIGN KEY (`restauration_id`) REFERENCES `restauration` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D2F2C8B49D1C3019` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `participant_potions_depart`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `participant_potions_depart` (
  `participant_id` int NOT NULL,
  `potion_id` int NOT NULL,
  PRIMARY KEY (`participant_id`,`potion_id`),
  KEY `IDX_E4DE0E59D1C3019` (`participant_id`),
  KEY `IDX_E4DE0E57126B348` (`potion_id`),
  CONSTRAINT `FK_D485198A5E315343` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D485198A7126B349` FOREIGN KEY (`potion_id`) REFERENCES `potion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `groupe_id` int DEFAULT NULL,
  `classe_id` int NOT NULL,
  `age_id` int NOT NULL,
  `genre_id` int NOT NULL,
  `nom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `surnom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `intrigue` tinyint(1) DEFAULT NULL,
  `renomme` int DEFAULT NULL,
  `photo` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `xp` int DEFAULT NULL,
  `territoire_id` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `materiel` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `vivant` tinyint(1) NOT NULL,
  `age_reel` int DEFAULT NULL,
  `trombineUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `richesse` int DEFAULT NULL,
  `heroisme` int DEFAULT NULL,
  `sensible` tinyint(1) DEFAULT NULL,
  `bracelet` tinyint DEFAULT NULL,
  `scenariste_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_groupe1_idx` (`groupe_id`),
  KEY `fk_personnage_archetype1_idx` (`classe_id`),
  KEY `fk_personnage_age1_idx` (`age_id`),
  KEY `fk_personnage_genre1_idx` (`genre_id`),
  KEY `fk_personnage_territoire1_idx` (`territoire_id`),
  KEY `fk_personnage_user1_idx` (`user_id`),
  KEY `IDX_6AEA486D1674CEC6` (`scenariste_id`),
  CONSTRAINT `FK_6AEA486D1674CEC6` FOREIGN KEY (`scenariste_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_6AEA486D4296D31F` FOREIGN KEY (`genre_id`) REFERENCES `genre` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6AEA486D7A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6AEA486D8F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6AEA486DA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6AEA486DCC80CD12` FOREIGN KEY (`age_id`) REFERENCES `age` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6AEA486DD0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_anomalie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_anomalie` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `detail` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `attendu` int DEFAULT NULL,
  `reel` int DEFAULT NULL,
  `calcule_le` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_personnage_anomalie_code` (`code`),
  KEY `IDX_6718E325E315342` (`personnage_id`),
  CONSTRAINT `FK_PERSONNAGE_ANOMALIE_PERSONNAGE` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_apprentissage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_apprentissage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int DEFAULT NULL,
  `enseignant_id` int NOT NULL,
  `date_enseignement` int DEFAULT NULL,
  `date_usage` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `competence_id` int NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_EA259B515E315342` (`personnage_id`),
  KEY `IDX_EA259B51E455FCC0` (`enseignant_id`),
  KEY `IDX_EA259B5115761DAB` (`competence_id`),
  CONSTRAINT `FK_EA259B5115761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`),
  CONSTRAINT `FK_EA259B515E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_EA259B51E455FCC0` FOREIGN KEY (`enseignant_id`) REFERENCES `personnage` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_background`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_background` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `user_id` int unsigned NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `creation_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `gn_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_background_personnage1_idx` (`personnage_id`),
  KEY `fk_personnage_background_user1_idx` (`user_id`),
  KEY `IDX_273D6F45AFC9C052` (`gn_id`),
  CONSTRAINT `FK_273D6F455E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_273D6F45A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_273D6F45AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_bonus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_bonus` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `bonus_id` int NOT NULL,
  `creation_date` datetime DEFAULT NULL,
  `status` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `espece_id` int DEFAULT NULL,
  `source` varchar(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `territoire_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_personnage_bonus_origine` (`personnage_id`,`bonus_id`,`territoire_id`),
  KEY `fk_personnage_idx` (`personnage_id`),
  KEY `fk_bonus_idx` (`bonus_id`),
  KEY `fk_personnage_bonus_espece_idx` (`espece_id`),
  KEY `fk_personnage_bonus_territoire_idx` (`territoire_id`),
  CONSTRAINT `FK_35CB73402D191E7A` FOREIGN KEY (`espece_id`) REFERENCES `espece` (`id`),
  CONSTRAINT `FK_35CB73405E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_35CB734069545666` FOREIGN KEY (`bonus_id`) REFERENCES `bonus` (`id`),
  CONSTRAINT `FK_35CB7340D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_has_document`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_has_document` (
  `personnage_id` int NOT NULL,
  `Document_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`Document_id`),
  KEY `IDX_EFBB065F5E315342` (`personnage_id`),
  KEY `IDX_EFBB065F45A3F7E0` (`Document_id`),
  CONSTRAINT `FK_EFBB065F45A3F7E0` FOREIGN KEY (`Document_id`) REFERENCES `document` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_EFBB065F5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_has_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_has_item` (
  `personnage_id` int NOT NULL,
  `item_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`item_id`),
  KEY `IDX_356CD1EF5E315342` (`personnage_id`),
  KEY `IDX_356CD1EF126F525E` (`item_id`),
  CONSTRAINT `FK_356CD1EF5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_has_question`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_has_question` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `question_id` int unsigned NOT NULL,
  `reponse` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_has_question_personnage1_idx` (`personnage_id`),
  KEY `fk_personnage_has_question_question1_idx` (`question_id`),
  CONSTRAINT `FK_8125C5671E27F6BF` FOREIGN KEY (`question_id`) REFERENCES `question` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8125C5675E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_has_technologie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_has_technologie` (
  `personnage_id` int NOT NULL,
  `technologie_id` int unsigned NOT NULL,
  PRIMARY KEY (`personnage_id`,`technologie_id`),
  KEY `IDX_65F62F935E315342` (`personnage_id`),
  KEY `IDX_65F62F93261A27D2` (`technologie_id`),
  CONSTRAINT `FK_65F62F93261A27D2` FOREIGN KEY (`technologie_id`) REFERENCES `technologie` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_65F62F935E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_has_token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_has_token` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `token_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `annees_age` int NOT NULL DEFAULT '0',
  `annees_esperance` int NOT NULL DEFAULT '0',
  `motif` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_95A714455E315342` (`personnage_id`),
  KEY `fk_personnage_has_token_token1_idx` (`token_id`),
  CONSTRAINT `FK_95A7144541DEE7B9` FOREIGN KEY (`token_id`) REFERENCES `token` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_95A714455E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_ingredient` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `ingredient_id` int NOT NULL,
  `nombre` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_F0FAA3655E315342` (`personnage_id`),
  KEY `fk_personnage_ingredient_ingredient1_idx` (`ingredient_id`),
  CONSTRAINT `FK_F0FAA3655E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_F0FAA365933FE08C` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredient` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_langues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_langues` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `langue_id` int NOT NULL,
  `source` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `trigger_tag` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_langues_personnage1_idx` (`personnage_id`),
  KEY `fk_personnage_langues_langue1_idx` (`langue_id`),
  CONSTRAINT `FK_3D820E582AADBACD` FOREIGN KEY (`langue_id`) REFERENCES `langue` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_3D820E585E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_religion_description`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_religion_description` (
  `personnage_id` int NOT NULL,
  `religion_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`religion_id`),
  KEY `IDX_874677E25E315342` (`personnage_id`),
  KEY `IDX_874677E2B7850CBD` (`religion_id`),
  CONSTRAINT `FK_874677E25E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_874677E2B7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_ressource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_ressource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `ressource_id` int NOT NULL,
  `nombre` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_A286E0845E315342` (`personnage_id`),
  KEY `fk_personnage_ressource_ressource1_idx` (`ressource_id`),
  CONSTRAINT `FK_A286E0845E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_A286E084FC6CD52A` FOREIGN KEY (`ressource_id`) REFERENCES `ressource` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_secondaire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_secondaire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classe_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_secondaire_classe1_idx` (`classe_id`),
  CONSTRAINT `FK_EACE838A8F5EA509` FOREIGN KEY (`classe_id`) REFERENCES `classe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_secondaire_competence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_secondaire_competence` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_secondaire_id` int NOT NULL,
  `competence_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_secondaire_competences_personnage_secondaire_idx` (`personnage_secondaire_id`),
  KEY `fk_personnage_secondaire_competences_competence1_idx` (`competence_id`),
  CONSTRAINT `FK_DF6A66D15761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_DF6A66DE6917FB3` FOREIGN KEY (`personnage_secondaire_id`) REFERENCES `personnage_secondaire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_secondaires_competences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_secondaires_competences` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_secondaire_id` int NOT NULL,
  `competence_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_secondaires_competences_personnage_secondaire_idx` (`personnage_secondaire_id`),
  KEY `fk_personnage_secondaires_competences_competence1_idx` (`competence_id`),
  CONSTRAINT `FK_A871317815761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_A8713178E6917FB3` FOREIGN KEY (`personnage_secondaire_id`) REFERENCES `personnage_secondaire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_secondaires_skills`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_secondaires_skills` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_secondaire_id` int NOT NULL,
  `competence_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_personnage_secondaire_skills_personnage_secondaire_idx` (`personnage_secondaire_id`),
  KEY `fk_personnage_secondaire_skills_competence1_idx` (`competence_id`),
  CONSTRAINT `FK_C410AE5015761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_C410AE50E6917FB3` FOREIGN KEY (`personnage_secondaire_id`) REFERENCES `personnage_secondaire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnage_trigger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnage_trigger` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `tag` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `done` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `choice_label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gn_id` int DEFAULT NULL,
  `potion_id` int DEFAULT NULL,
  `sort_id` int DEFAULT NULL,
  `source` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_trigger_personnage1_idx` (`personnage_id`),
  KEY `IDX_3674375CAFC9C052` (`gn_id`),
  KEY `IDX_3674375C7126B348` (`potion_id`),
  KEY `IDX_3674375C47013001` (`sort_id`),
  CONSTRAINT `FK_3674375C47013001` FOREIGN KEY (`sort_id`) REFERENCES `sort` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_3674375C5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_3674375C7126B348` FOREIGN KEY (`potion_id`) REFERENCES `potion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_3674375CAFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_chronologie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_chronologie` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `evenement` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `annee` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_3F01054A5E315342` (`personnage_id`),
  CONSTRAINT `FK_6ECC33456843` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_competences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_competences` (
  `competence_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  PRIMARY KEY (`competence_id`,`personnage_id`),
  KEY `IDX_8AED412315761DAB` (`competence_id`),
  KEY `IDX_8AED41235E315342` (`personnage_id`),
  CONSTRAINT `FK_8AED412315761DAB` FOREIGN KEY (`competence_id`) REFERENCES `competence` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8AED41235E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_connaissances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_connaissances` (
  `personnage_id` int NOT NULL,
  `connaissance_id` int unsigned NOT NULL,
  PRIMARY KEY (`personnage_id`,`connaissance_id`),
  KEY `IDX_3F5B4C1D5E315342` (`personnage_id`),
  KEY `IDX_3F5B4C1D68A34E8E` (`connaissance_id`),
  CONSTRAINT `FK_3F5B4C1D5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`),
  CONSTRAINT `FK_3F5B4C1D68A34E8E` FOREIGN KEY (`connaissance_id`) REFERENCES `connaissance` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_domaines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_domaines` (
  `personnage_id` int NOT NULL,
  `domaine_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`domaine_id`),
  KEY `IDX_C31CED645E315342` (`personnage_id`),
  KEY `IDX_C31CED644272FC9F` (`domaine_id`),
  CONSTRAINT `FK_C31CED644272FC9F` FOREIGN KEY (`domaine_id`) REFERENCES `domaine` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_C31CED645E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_lignee`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_lignee` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `parent1_id` int DEFAULT NULL,
  `parent2_id` int DEFAULT NULL,
  `lignee_id` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_E0C9F0805E315342` (`personnage_id`),
  KEY `IDX_E0C9F080861B2665` (`parent1_id`),
  KEY `IDX_E0C9F08094AE898B` (`parent2_id`),
  KEY `IDX_E0C9F0802B3F22E1` (`lignee_id`),
  CONSTRAINT `FK_6ECC33456844` FOREIGN KEY (`parent1_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6ECC33456845` FOREIGN KEY (`parent2_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_6ECC33456847` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_E0C9F0802B3F22E1` FOREIGN KEY (`lignee_id`) REFERENCES `lignees` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_potions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_potions` (
  `personnage_id` int NOT NULL,
  `potion_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`potion_id`),
  KEY `IDX_D485198A5E315342` (`personnage_id`),
  KEY `IDX_D485198A7126B348` (`potion_id`),
  CONSTRAINT `FK_D485198A5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_D485198A7126B348` FOREIGN KEY (`potion_id`) REFERENCES `potion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_prieres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_prieres` (
  `priere_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`priere_id`),
  KEY `IDX_4E610DACA8227EF5` (`priere_id`),
  KEY `IDX_4E610DAC5E315342` (`personnage_id`),
  CONSTRAINT `FK_4E610DAC5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_4E610DACA8227EF5` FOREIGN KEY (`priere_id`) REFERENCES `priere` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_religions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_religions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `religion_id` int NOT NULL,
  `religion_level_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `verrouille` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `fk_personnage_religion_religion1_idx` (`religion_id`),
  KEY `fk_personnage_religion_religion_level1_idx` (`religion_level_id`),
  KEY `fk_personnages_religions_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_8530B75F423EA53D` FOREIGN KEY (`religion_level_id`) REFERENCES `religion_level` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8530B75F5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8530B75FB7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personnages_sorts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personnages_sorts` (
  `personnage_id` int NOT NULL,
  `sort_id` int NOT NULL,
  PRIMARY KEY (`personnage_id`,`sort_id`),
  KEY `IDX_8ABC9FD75E315342` (`personnage_id`),
  KEY `IDX_8ABC9FD747013001` (`sort_id`),
  CONSTRAINT `FK_8ABC9FD747013001` FOREIGN KEY (`sort_id`) REFERENCES `sort` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8ABC9FD75E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `photo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `photo` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extension` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `real_name` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` longblob,
  `creation_date` datetime DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `filename` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `postulant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `postulant` (
  `id` int NOT NULL AUTO_INCREMENT,
  `secondary_group_id` int NOT NULL,
  `personnage_id` int NOT NULL,
  `date` datetime DEFAULT NULL,
  `explanation` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `waiting` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_postulant_secondary_group1_idx` (`secondary_group_id`),
  KEY `fk_postulant_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_F79395125E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_F793951265F50501` FOREIGN KEY (`secondary_group_id`) REFERENCES `secondary_group` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `potion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `potion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `niveau` int NOT NULL,
  `numero` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `priere`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `priere` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `annonce` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sphere_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_priere_sphere1_idx` (`sphere_id`),
  CONSTRAINT `FK_1111202C75FD4EF9` FOREIGN KEY (`sphere_id`) REFERENCES `sphere` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `proprietaire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `proprietaire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `adresse` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mail` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tel` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pugilat_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pugilat_history` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `date` datetime NOT NULL,
  `pugilat` int NOT NULL,
  `explication` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_pugilat_history_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_864C39CB5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `qr_code_scan_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `qr_code_scan_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `participant_id` int DEFAULT NULL,
  `item_id` int unsigned DEFAULT NULL,
  `date` datetime NOT NULL,
  `allowed` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_4F1CE7B0A76ED395` (`user_id`),
  KEY `IDX_4F1CE7B09D1C3019` (`participant_id`),
  KEY `IDX_4F1CE7B0126F525E` (`item_id`),
  CONSTRAINT `FK_4F1CE7B0126F525E` FOREIGN KEY (`item_id`) REFERENCES `item` (`id`),
  CONSTRAINT `FK_4F1CE7B09D1C3019` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`),
  CONSTRAINT `FK_4F1CE7B0A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quality`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `quality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `numero` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quality_valeur`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `quality_valeur` (
  `id` int NOT NULL AUTO_INCREMENT,
  `quality_id` int NOT NULL,
  `monnaie_id` int NOT NULL,
  `nombre` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_quality_valeur_qualite1_idx` (`quality_id`),
  KEY `fk_quality_valeur_monnaie1_idx` (`monnaie_id`),
  CONSTRAINT `FK_A480028F98D3FE22` FOREIGN KEY (`monnaie_id`) REFERENCES `monnaie` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_A480028FBCFC6D57` FOREIGN KEY (`quality_id`) REFERENCES `quality` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `question`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `choix` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_question_user1_idx` (`user_id`),
  CONSTRAINT `FK_B6F7494EA76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rangement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rangement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `localisation_id` int NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `precision` varchar(450) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_rangement_localisation1_idx` (`localisation_id`),
  CONSTRAINT `FK_90F17AA6C68BE09C` FOREIGN KEY (`localisation_id`) REFERENCES `localisation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rarete`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rarete` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `refresh_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `refresh_tokens` (
  `refresh_token` varchar(128) NOT NULL,
  `username` varchar(255) NOT NULL,
  `valid` datetime NOT NULL,
  `family` varchar(32) DEFAULT NULL,
  `family_valid` datetime DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_9BACE7E1C74F2195` (`refresh_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `relecture`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `relecture` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `intrigue_id` int unsigned NOT NULL,
  `date` datetime NOT NULL,
  `statut` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remarque` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `fk_relecture_user1_idx` (`user_id`),
  KEY `fk_relecture_intrigue1_idx` (`intrigue_id`),
  CONSTRAINT `FK_FC5CF714631F6BDE` FOREIGN KEY (`intrigue_id`) REFERENCES `intrigue` (`id`),
  CONSTRAINT `FK_FC5CF714A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `religion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `religion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `blason` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description_orga` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_fervent` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_pratiquant` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `description_fanatique` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `secret` tinyint DEFAULT '0',
  `insensible_sanctuaire` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `religion_description`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `religion_description` (
  `id` int NOT NULL AUTO_INCREMENT,
  `religion_id` int NOT NULL,
  `religion_level_id` int NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_religion_description_religion1_idx` (`religion_id`),
  KEY `fk_religion_description_religion_level1_idx` (`religion_level_id`),
  CONSTRAINT `FK_209A3DCE423EA53D` FOREIGN KEY (`religion_level_id`) REFERENCES `religion_level` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_209A3DCEB7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `religion_level`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `religion_level` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `index` int NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `religions_spheres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `religions_spheres` (
  `sphere_id` int NOT NULL,
  `religion_id` int NOT NULL,
  PRIMARY KEY (`sphere_id`,`religion_id`),
  KEY `IDX_65855EBE75FD4EF9` (`sphere_id`),
  KEY `IDX_65855EBEB7850CBD` (`religion_id`),
  CONSTRAINT `FK_65855EBE75FD4EF9` FOREIGN KEY (`sphere_id`) REFERENCES `sphere` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_65855EBEB7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `renomme_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `renomme_history` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `renomme` int NOT NULL,
  `explication` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `date` datetime NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_renomme_history_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_40D972425E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reponse`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reponse` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `participant_id` int NOT NULL,
  `question_id` int unsigned NOT NULL,
  `reponse` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_reponse_participant1_idx` (`participant_id`),
  KEY `fk_reponse_idx` (`question_id`),
  CONSTRAINT `FK_5FB6DEC71E27F6BF` FOREIGN KEY (`question_id`) REFERENCES `question` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_5FB6DEC79D1C3019` FOREIGN KEY (`participant_id`) REFERENCES `participant` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ressource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ressource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rarete_id` int NOT NULL,
  `label` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_ressource_rarete1_idx` (`rarete_id`),
  CONSTRAINT `FK_939F45449E795D2F` FOREIGN KEY (`rarete_id`) REFERENCES `rarete` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `restauration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `restauration` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `bon_enveloppe` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `restriction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `restriction` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(90) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `auteur_id` int unsigned NOT NULL,
  `creation_date` datetime DEFAULT NULL,
  `update_date` datetime DEFAULT NULL,
  `code` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `categorie` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ordre` int NOT NULL DEFAULT '0',
  `actif` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `UNIQ_7A999BCE77153098` (`code`),
  KEY `fk_restriction_user1_idx` (`auteur_id`),
  CONSTRAINT `FK_7A999BCE60BB6FE6` FOREIGN KEY (`auteur_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rule` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rulebook_domaine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rulebook_domaine` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(40) NOT NULL,
  `titre` varchar(150) NOT NULL,
  `position` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_rulebook_domaine_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rulebook_regle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rulebook_regle` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `titre` varchar(200) NOT NULL,
  `position` int NOT NULL DEFAULT '0',
  `texte_clair` longtext,
  `detail_technique` longtext,
  `statut` varchar(20) NOT NULL,
  `tests_refs` json NOT NULL,
  `publiee` tinyint NOT NULL DEFAULT '0',
  `version` int NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `domaine_id` int NOT NULL,
  `updated_by_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_rulebook_regle_code` (`code`),
  KEY `IDX_6C32881E4272FC9F` (`domaine_id`),
  KEY `IDX_6C32881E896DBBDE` (`updated_by_id`),
  KEY `idx_rulebook_regle_statut` (`statut`),
  CONSTRAINT `FK_6C32881E4272FC9F` FOREIGN KEY (`domaine_id`) REFERENCES `rulebook_domaine` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_6C32881E896DBBDE` FOREIGN KEY (`updated_by_id`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rulebook_revision`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rulebook_revision` (
  `id` int NOT NULL AUTO_INCREMENT,
  `version` int NOT NULL,
  `titre` varchar(200) NOT NULL,
  `texte_clair` longtext,
  `detail_technique` longtext,
  `statut` varchar(20) NOT NULL,
  `publiee` tinyint NOT NULL DEFAULT '0',
  `motif` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `regle_id` int NOT NULL,
  `auteur_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_rulebook_revision_regle_version` (`regle_id`,`version`),
  KEY `IDX_A80589528E12947B` (`regle_id`),
  KEY `IDX_A805895260BB6FE6` (`auteur_id`),
  CONSTRAINT `FK_A805895260BB6FE6` FOREIGN KEY (`auteur_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_A80589528E12947B` FOREIGN KEY (`regle_id`) REFERENCES `rulebook_regle` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rumeur`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rumeur` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `territoire_id` int DEFAULT NULL,
  `user_id` int unsigned NOT NULL,
  `text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `creation_date` datetime NOT NULL,
  `update_date` datetime NOT NULL,
  `visibility` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `gn_id` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_rumeur_territoire1_idx` (`territoire_id`),
  KEY `fk_rumeur_user1_idx` (`user_id`),
  KEY `fk_rumeur_gn1_idx` (`gn_id`),
  CONSTRAINT `FK_AD09D960A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_AD09D960AFC9C052` FOREIGN KEY (`gn_id`) REFERENCES `gn` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_AD09D960D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `secondary_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `secondary_group` (
  `id` int NOT NULL AUTO_INCREMENT,
  `secondary_group_type_id` int NOT NULL,
  `personnage_id` int DEFAULT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description_secrete` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `secret` tinyint(1) DEFAULT NULL,
  `materiel` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discord` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `private` tinyint(1) DEFAULT NULL,
  `scenariste_id` int unsigned DEFAULT NULL,
  `show_discord` tinyint(1) DEFAULT NULL,
  `discord_ignore` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `fk_secondary_groupe_secondary_group_type1_idx` (`secondary_group_type_id`),
  KEY `fk_secondary_group_personnage1_idx` (`personnage_id`),
  KEY `IDX_717A91A31674CEC6` (`scenariste_id`),
  CONSTRAINT `FK_717A91A31674CEC6` FOREIGN KEY (`scenariste_id`) REFERENCES `user` (`id`),
  CONSTRAINT `FK_717A91A35E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_717A91A3B27217D1` FOREIGN KEY (`secondary_group_type_id`) REFERENCES `secondary_group_type` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `secondary_group_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `secondary_group_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sort`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sort` (
  `id` int NOT NULL AUTO_INCREMENT,
  `domaine_id` int NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `fk_sort_domaine1_idx` (`domaine_id`),
  CONSTRAINT `FK_5124F2224272FC9F` FOREIGN KEY (`domaine_id`) REFERENCES `domaine` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sorts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sorts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `domaine_id` int NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `niveau` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_sorts_domaine1_idx` (`domaine_id`),
  CONSTRAINT `FK_CE3FAA1D4272FC9F` FOREIGN KEY (`domaine_id`) REFERENCES `domaine` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sphere`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sphere` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `statut`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `statut` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tag` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `technologie`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `technologie` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` tinyint(1) NOT NULL DEFAULT '0',
  `documentUrl` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `competence_family_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_AD813674F7EB2017` (`competence_family_id`),
  CONSTRAINT `FK_AD813674F7EB2017` FOREIGN KEY (`competence_family_id`) REFERENCES `competence_family` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `technologies_ressources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `technologies_ressources` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `technologie_id` int unsigned DEFAULT NULL,
  `ressource_id` int DEFAULT NULL,
  `quantite` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_B15E3D68261A27D2` (`technologie_id`),
  KEY `IDX_B15E3D68FC6CD52A` (`ressource_id`),
  CONSTRAINT `FK_B15E3D68261A27D2` FOREIGN KEY (`technologie_id`) REFERENCES `technologie` (`id`),
  CONSTRAINT `FK_B15E3D68FC6CD52A` FOREIGN KEY (`ressource_id`) REFERENCES `ressource` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `territoire_id` int DEFAULT NULL,
  `territoire_guerre_id` int DEFAULT NULL,
  `appelation_id` int DEFAULT NULL,
  `langue_id` int DEFAULT NULL,
  `religion_id` int DEFAULT NULL,
  `nom` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `capitale` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `politique` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dirigeant` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `population` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `symbole` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tech_level` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type_racial` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `inspiration` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `armes_predilection` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `vetements` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `noms_masculin` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `noms_feminin` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `frontieres` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `geojson` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `color` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `groupe_id` int DEFAULT NULL,
  `tresor` int DEFAULT NULL,
  `resistance` int DEFAULT NULL,
  `blason` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description_secrete` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `statut` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `culture_id` int DEFAULT NULL,
  `ordre_social` int NOT NULL,
  `allowed_in_character_creation` tinyint NOT NULL DEFAULT '1',
  `sanctuaire_religion_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_territoire_territoire1_idx` (`territoire_id`),
  KEY `fk_territoire_territoire_guerre1_idx` (`territoire_guerre_id`),
  KEY `fk_territoire_appelation1_idx` (`appelation_id`),
  KEY `fk_territoire_langue1_idx` (`langue_id`),
  KEY `fk_territoire_religion1_idx` (`religion_id`),
  KEY `fk_territoire_groupe1_idx` (`groupe_id`),
  KEY `fk_territoire_culture1_idx` (`culture_id`),
  KEY `IDX_B8655F5432DE21F` (`sanctuaire_religion_id`),
  CONSTRAINT `FK_B8655F542AADBACD` FOREIGN KEY (`langue_id`) REFERENCES `langue` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B8655F5432DE21F` FOREIGN KEY (`sanctuaire_religion_id`) REFERENCES `religion` (`id`),
  CONSTRAINT `FK_B8655F54682CA693` FOREIGN KEY (`territoire_guerre_id`) REFERENCES `territoire_guerre` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B8655F547A45358C` FOREIGN KEY (`groupe_id`) REFERENCES `groupe` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B8655F54B108249D` FOREIGN KEY (`culture_id`) REFERENCES `culture` (`id`),
  CONSTRAINT `FK_B8655F54B7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B8655F54D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B8655F54F9E65DDB` FOREIGN KEY (`appelation_id`) REFERENCES `appelation` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_exportation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_exportation` (
  `territoire_id` int NOT NULL,
  `ressource_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`ressource_id`),
  KEY `IDX_BC24449DD0F97A8` (`territoire_id`),
  KEY `IDX_BC24449DFC6CD52A` (`ressource_id`),
  CONSTRAINT `FK_BC24449DD0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_BC24449DFC6CD52A` FOREIGN KEY (`ressource_id`) REFERENCES `ressource` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_frontalier_culturel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_frontalier_culturel` (
  `territoire_id` int NOT NULL,
  `territoire_frontalier_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`territoire_frontalier_id`),
  KEY `IDX_D6BB3C63D0F97A8` (`territoire_id`),
  KEY `IDX_D6BB3C6354A2AE92` (`territoire_frontalier_id`),
  CONSTRAINT `FK_D6BB3C6354A2AE92` FOREIGN KEY (`territoire_frontalier_id`) REFERENCES `territoire` (`id`),
  CONSTRAINT `FK_D6BB3C63D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_guerre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_guerre` (
  `id` int NOT NULL AUTO_INCREMENT,
  `puissance` int DEFAULT NULL,
  `puissance_max` int DEFAULT NULL,
  `protection` int DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_has_construction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_has_construction` (
  `territoire_id` int NOT NULL,
  `construction_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`construction_id`),
  KEY `IDX_FEB4D8E9D0F97A8` (`territoire_id`),
  KEY `IDX_FEB4D8E9CF48117A` (`construction_id`),
  CONSTRAINT `FK_FEB4D8E9CF48117A` FOREIGN KEY (`construction_id`) REFERENCES `construction` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_FEB4D8E9D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_has_loi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_has_loi` (
  `loi_id` int NOT NULL,
  `territoire_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`loi_id`),
  KEY `IDX_5470401BAB82AB5` (`loi_id`),
  KEY `IDX_5470401BD0F97A8` (`territoire_id`),
  CONSTRAINT `FK_5470401BAB82AB5` FOREIGN KEY (`loi_id`) REFERENCES `loi` (`id`),
  CONSTRAINT `FK_5470401BD0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_importation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_importation` (
  `territoire_id` int NOT NULL,
  `ressource_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`ressource_id`),
  KEY `IDX_77B99CF6D0F97A8` (`territoire_id`),
  KEY `IDX_77B99CF6FC6CD52A` (`ressource_id`),
  CONSTRAINT `FK_77B99CF6D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_77B99CF6FC6CD52A` FOREIGN KEY (`ressource_id`) REFERENCES `ressource` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_ingredient` (
  `territoire_id` int NOT NULL,
  `ingredient_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`ingredient_id`),
  KEY `IDX_9B7BF292D0F97A8` (`territoire_id`),
  KEY `IDX_9B7BF292933FE08C` (`ingredient_id`),
  CONSTRAINT `FK_9B7BF292933FE08C` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredient` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_9B7BF292D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_langue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_langue` (
  `territoire_id` int NOT NULL,
  `langue_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`langue_id`),
  KEY `IDX_C9327BC3D0F97A8` (`territoire_id`),
  KEY `IDX_C9327BC32AADBACD` (`langue_id`),
  CONSTRAINT `FK_C9327BC32AADBACD` FOREIGN KEY (`langue_id`) REFERENCES `langue` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_C9327BC3D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_quete`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_quete` (
  `territoire_id` int NOT NULL,
  `territoire_cible_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`territoire_cible_id`),
  KEY `IDX_63718DCD0F97A8` (`territoire_id`),
  KEY `IDX_63718DCB011823` (`territoire_cible_id`),
  CONSTRAINT `FK_63718DCB011823` FOREIGN KEY (`territoire_cible_id`) REFERENCES `territoire` (`id`),
  CONSTRAINT `FK_63718DCD0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `territoire_religion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `territoire_religion` (
  `territoire_id` int NOT NULL,
  `religion_id` int NOT NULL,
  PRIMARY KEY (`territoire_id`,`religion_id`),
  KEY `IDX_B23AB2D3D0F97A8` (`territoire_id`),
  KEY `IDX_B23AB2D3B7850CBD` (`religion_id`),
  CONSTRAINT `FK_B23AB2D3B7850CBD` FOREIGN KEY (`religion_id`) REFERENCES `religion` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_B23AB2D3D0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `titre`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `titre` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `renomme` int NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `titre_territoire`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `titre_territoire` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titre_id` int NOT NULL,
  `territoire_id` int NOT NULL,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_titre_territoire_titre1_idx` (`titre_id`),
  KEY `fk_titre_territoire_territoire1_idx` (`territoire_id`),
  CONSTRAINT `FK_FA93160ED0F97A8` FOREIGN KEY (`territoire_id`) REFERENCES `territoire` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_FA93160ED54FAE5E` FOREIGN KEY (`titre_id`) REFERENCES `titre` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `token`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `token` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tag` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `annees_age` int NOT NULL DEFAULT '0',
  `annees_esperance` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trigger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `trigger` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_id` int NOT NULL,
  `tag` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `done` tinyint(1) NOT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_trigger_idx` (`personnage_id`) USING BTREE,
  CONSTRAINT `FK_1A6B0F5D5E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `etat_civil_id` int DEFAULT NULL,
  `email` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `salt` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `rights` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `creation_date` datetime NOT NULL,
  `username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `isEnabled` tinyint(1) NOT NULL,
  `confirmationToken` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `timePasswordResetRequested` int unsigned DEFAULT NULL,
  `discr` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `trombineUrl` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `lastConnectionDate` datetime DEFAULT NULL,
  `personnage_id` int DEFAULT NULL,
  `coeur` int DEFAULT NULL,
  `roles` json NOT NULL COMMENT '(DC2Type:json)',
  `is_enabled` tinyint DEFAULT NULL,
  `pwd` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `email_contact` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `passwordResetTtl` int DEFAULT NULL,
  `discord_pseudo` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `ui_theme` varchar(16) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `discord_id` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `restrictions_saisies_le` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email_UNIQUE` (`email`),
  UNIQUE KEY `username_UNIQUE` (`username`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  UNIQUE KEY `UNIQ_8D93D64943349DE` (`discord_id`),
  KEY `fk_user_etat_civil1_idx` (`etat_civil_id`),
  KEY `fk_user_personnage1_idx` (`personnage_id`),
  CONSTRAINT `FK_8D93D649191476EE` FOREIGN KEY (`etat_civil_id`) REFERENCES `etat_civil` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_8D93D6495E315342` FOREIGN KEY (`personnage_id`) REFERENCES `personnage` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_has_restriction`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_has_restriction` (
  `user_id` int unsigned NOT NULL,
  `restriction_id` int NOT NULL,
  PRIMARY KEY (`user_id`,`restriction_id`),
  KEY `IDX_1A57746A76ED395` (`user_id`),
  KEY `IDX_1A57746E6160631` (`restriction_id`),
  CONSTRAINT `FK_1A57746A76ED395` FOREIGN KEY (`user_id`) REFERENCES `user` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `FK_1A57746E6160631` FOREIGN KEY (`restriction_id`) REFERENCES `restriction` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `xp_report`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `xp_report` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personnage_mort_id` int NOT NULL,
  `personnage_beneficiaire_id` int NOT NULL,
  `experience_gain_id` int DEFAULT NULL,
  `auteur_id` int unsigned DEFAULT NULL,
  `mode` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `xp_base` int NOT NULL,
  `xp_reporte` int NOT NULL,
  `force` tinyint NOT NULL DEFAULT '0',
  `motif` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `est_declare` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_xp_report_mort` (`personnage_mort_id`),
  UNIQUE KEY `uniq_xp_report_beneficiaire` (`personnage_beneficiaire_id`),
  UNIQUE KEY `UNIQ_A152AB8A83251356` (`experience_gain_id`),
  KEY `IDX_A152AB8A60BB6FE6` (`auteur_id`),
  CONSTRAINT `FK_A152AB8A60BB6FE6` FOREIGN KEY (`auteur_id`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_XP_REPORT_BENEF` FOREIGN KEY (`personnage_beneficiaire_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE,
  CONSTRAINT `FK_XP_REPORT_GAIN` FOREIGN KEY (`experience_gain_id`) REFERENCES `experience_gain` (`id`) ON DELETE SET NULL,
  CONSTRAINT `FK_XP_REPORT_MORT` FOREIGN KEY (`personnage_mort_id`) REFERENCES `personnage` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

