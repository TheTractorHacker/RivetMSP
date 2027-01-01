/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
DROP TABLE IF EXISTS `accounting_entity_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_entity_map` (
  `map_id` int(11) NOT NULL AUTO_INCREMENT,
  `map_accounting_id` int(11) NOT NULL,
  `map_local_type` varchar(20) NOT NULL,
  `map_local_id` int(11) NOT NULL,
  `map_remote_id` varchar(64) DEFAULT NULL,
  `map_remote_name` varchar(255) DEFAULT NULL,
  `map_local_subtype` varchar(20) DEFAULT NULL,
  `map_remote_sync_token` varchar(32) DEFAULT NULL,
  `map_last_synced_at` datetime NOT NULL DEFAULT current_timestamp(),
  `map_provider` varchar(30) NOT NULL DEFAULT '',
  `map_realm_id` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`map_id`),
  UNIQUE KEY `uniq_map` (`map_accounting_id`,`map_local_type`,`map_local_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `accounting_integrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_integrations` (
  `accounting_id` int(11) NOT NULL AUTO_INCREMENT,
  `accounting_provider` varchar(30) NOT NULL DEFAULT 'quickbooks_online',
  `accounting_realm_id` varchar(64) DEFAULT NULL,
  `accounting_client_id` varchar(255) DEFAULT NULL,
  `accounting_client_secret` text DEFAULT NULL,
  `accounting_environment` varchar(20) NOT NULL DEFAULT 'production',
  `accounting_refresh_token` text DEFAULT NULL,
  `accounting_access_token` text DEFAULT NULL,
  `accounting_token_expires_at` datetime DEFAULT NULL,
  `accounting_default_income_account_id` varchar(64) DEFAULT NULL,
  `accounting_auto_push` tinyint(4) NOT NULL DEFAULT 1,
  `accounting_enabled` tinyint(4) NOT NULL DEFAULT 0,
  `accounting_connected_at` datetime DEFAULT NULL,
  `accounting_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`accounting_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `accounting_sync_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_sync_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `log_accounting_id` int(11) NOT NULL,
  `log_local_type` varchar(20) DEFAULT NULL,
  `log_local_id` int(11) DEFAULT NULL,
  `log_status` varchar(20) DEFAULT NULL,
  `log_message` varchar(1000) DEFAULT NULL,
  `log_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `accounting_sync_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounting_sync_queue` (
  `queue_id` int(11) NOT NULL AUTO_INCREMENT,
  `queue_accounting_id` int(11) NOT NULL,
  `queue_local_type` varchar(20) NOT NULL,
  `queue_local_id` int(11) NOT NULL,
  `queue_op` varchar(10) NOT NULL DEFAULT 'push',
  `queue_status` enum('pending','processing','delivered','failed') NOT NULL DEFAULT 'pending',
  `queue_attempts` tinyint(4) NOT NULL DEFAULT 0,
  `queue_last_error` varchar(500) DEFAULT NULL,
  `queue_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `queue_next_attempt_at` datetime NOT NULL DEFAULT current_timestamp(),
  `queue_delivered_at` datetime DEFAULT NULL,
  PRIMARY KEY (`queue_id`),
  UNIQUE KEY `uniq_queue` (`queue_accounting_id`,`queue_local_type`,`queue_local_id`,`queue_op`),
  KEY `idx_status_next` (`queue_status`,`queue_next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounts` (
  `account_id` int(11) NOT NULL AUTO_INCREMENT,
  `account_name` varchar(200) NOT NULL,
  `account_description` varchar(250) DEFAULT NULL,
  `opening_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `account_currency_code` varchar(200) NOT NULL,
  `account_notes` text DEFAULT NULL,
  `account_type` int(6) DEFAULT NULL,
  `account_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `account_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `account_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_models`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_models` (
  `ai_model_id` int(11) NOT NULL AUTO_INCREMENT,
  `ai_model_name` varchar(200) NOT NULL,
  `ai_model_prompt` text DEFAULT NULL,
  `ai_model_use_case` varchar(200) DEFAULT NULL,
  `ai_model_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ai_model_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `ai_model_ai_provider_id` int(11) NOT NULL,
  PRIMARY KEY (`ai_model_id`),
  KEY `ai_model_ai_provider_id` (`ai_model_ai_provider_id`),
  CONSTRAINT `ai_models_ibfk_1` FOREIGN KEY (`ai_model_ai_provider_id`) REFERENCES `ai_providers` (`ai_provider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_providers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_providers` (
  `ai_provider_id` int(11) NOT NULL AUTO_INCREMENT,
  `ai_provider_name` varchar(200) NOT NULL,
  `ai_provider_api_url` varchar(200) NOT NULL,
  `ai_provider_api_key` text DEFAULT NULL,
  `ai_provider_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ai_provider_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`ai_provider_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_biometric_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_biometric_keys` (
  `user_id` int(11) NOT NULL,
  `device_public_key_pem` text NOT NULL,
  `key_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `key_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_keys` (
  `api_key_id` int(11) NOT NULL AUTO_INCREMENT,
  `api_key_name` varchar(255) NOT NULL,
  `api_key_secret` varchar(255) NOT NULL,
  `api_key_decrypt_hash` text NOT NULL,
  `api_key_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `api_key_expire` date NOT NULL,
  `api_key_client_id` int(11) NOT NULL DEFAULT 0,
  `api_key_permission` enum('read','write') NOT NULL DEFAULT 'write',
  PRIMARY KEY (`api_key_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `token_user_id` int(11) NOT NULL,
  `token_name` varchar(100) NOT NULL DEFAULT 'Mobile App',
  `token_hash` char(64) NOT NULL,
  `token_fcm_token` text DEFAULT NULL,
  `token_enc_master_key` varchar(300) DEFAULT NULL,
  `token_enc_master_iv` char(32) DEFAULT NULL,
  `token_enc_dek` text DEFAULT NULL,
  `token_last_used_at` datetime DEFAULT NULL,
  `token_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `token_user_id` (`token_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `app_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_logs` (
  `app_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `app_log_category` varchar(200) DEFAULT NULL,
  `app_log_type` enum('info','warning','error','debug') NOT NULL DEFAULT 'info',
  `app_log_details` text DEFAULT NULL,
  `app_log_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`app_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_credentials` (
  `credential_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  PRIMARY KEY (`credential_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `asset_credentials_ibfk_1` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE,
  CONSTRAINT `asset_credentials_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_custom`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_custom` (
  `asset_custom_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_custom_field_value` int(11) NOT NULL,
  `asset_custom_field_id` int(11) NOT NULL,
  `asset_custom_asset_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_custom_id`),
  KEY `asset_custom_asset_id` (`asset_custom_asset_id`),
  CONSTRAINT `asset_custom_ibfk_1` FOREIGN KEY (`asset_custom_asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_documents` (
  `asset_id` int(11) NOT NULL,
  `document_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_id`,`document_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `asset_documents_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `asset_documents_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_files` (
  `asset_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `asset_files_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `asset_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_history` (
  `asset_history_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_history_status` varchar(200) NOT NULL,
  `asset_history_description` varchar(255) NOT NULL,
  `asset_history_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `asset_history_asset_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_history_id`),
  KEY `asset_history_asset_id` (`asset_history_asset_id`),
  CONSTRAINT `asset_history_ibfk_1` FOREIGN KEY (`asset_history_asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_interface_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_interface_links` (
  `interface_link_id` int(11) NOT NULL AUTO_INCREMENT,
  `interface_a_id` int(11) NOT NULL,
  `interface_b_id` int(11) NOT NULL,
  `interface_link_type` varchar(100) DEFAULT NULL,
  `interface_link_status` varchar(50) DEFAULT NULL,
  `interface_link_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `interface_link_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`interface_link_id`),
  KEY `fk_interface_a` (`interface_a_id`),
  KEY `fk_interface_b` (`interface_b_id`),
  CONSTRAINT `fk_interface_a` FOREIGN KEY (`interface_a_id`) REFERENCES `asset_interfaces` (`interface_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_interface_b` FOREIGN KEY (`interface_b_id`) REFERENCES `asset_interfaces` (`interface_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_interfaces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_interfaces` (
  `interface_id` int(11) NOT NULL AUTO_INCREMENT,
  `interface_name` varchar(200) NOT NULL,
  `interface_description` varchar(200) DEFAULT NULL,
  `interface_type` varchar(50) DEFAULT NULL,
  `interface_mac` varchar(200) DEFAULT NULL,
  `interface_ip` varchar(200) DEFAULT NULL,
  `interface_nat_ip` varchar(200) DEFAULT NULL,
  `interface_ipv6` varchar(200) DEFAULT NULL,
  `interface_subnet` varchar(64) DEFAULT NULL,
  `interface_gateway` varchar(200) DEFAULT NULL,
  `interface_dns` varchar(255) DEFAULT NULL,
  `interface_notes` text DEFAULT NULL,
  `interface_primary` tinyint(1) DEFAULT 0,
  `interface_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `interface_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `interface_archived_at` datetime DEFAULT NULL,
  `interface_network_id` int(11) DEFAULT NULL,
  `interface_asset_id` int(11) NOT NULL,
  PRIMARY KEY (`interface_id`),
  KEY `interface_asset_id` (`interface_asset_id`),
  CONSTRAINT `asset_interfaces_ibfk_1` FOREIGN KEY (`interface_asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_notes` (
  `asset_note_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_note_type` varchar(200) NOT NULL,
  `asset_note` text DEFAULT NULL,
  `asset_note_created_by` int(11) NOT NULL,
  `asset_note_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `asset_note_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `asset_note_archived_at` datetime DEFAULT NULL,
  `asset_note_asset_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_note_id`),
  KEY `asset_note_asset_id` (`asset_note_asset_id`),
  CONSTRAINT `asset_notes_ibfk_1` FOREIGN KEY (`asset_note_asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_retire_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_retire_queue` (
  `queue_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `prev_status` varchar(200) DEFAULT NULL,
  `last_seen` datetime DEFAULT NULL,
  `stale_days` int(11) NOT NULL DEFAULT 0,
  `queue_status` enum('pending','confirmed','restored') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_at` datetime DEFAULT NULL,
  `decided_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`queue_id`),
  KEY `idx_asset_retire_queue_asset` (`asset_id`,`queue_status`),
  KEY `idx_asset_retire_queue_status` (`queue_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_rmm_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_rmm_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `integration_id` int(11) NOT NULL,
  `tactical_agent_id` varchar(200) DEFAULT NULL,
  `mesh_node_id` varchar(200) DEFAULT NULL,
  `hostname` varchar(200) DEFAULT NULL,
  `display_name` varchar(100) DEFAULT NULL,
  `rmm_status` varchar(20) DEFAULT 'unknown',
  `last_seen` datetime DEFAULT NULL,
  `os_name` varchar(200) DEFAULT NULL,
  `os_version` varchar(200) DEFAULT NULL,
  `manufacturer` varchar(200) DEFAULT NULL,
  `model` varchar(200) DEFAULT NULL,
  `cpu` varchar(300) DEFAULT NULL,
  `ram_gb` varchar(50) DEFAULT NULL,
  `logged_in_user` varchar(200) DEFAULT NULL,
  `last_sync` datetime DEFAULT NULL,
  `raw_data_json` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `rmm_status_changed_at` datetime DEFAULT NULL,
  `automation_processed_at` datetime DEFAULT NULL,
  `rmm_cpu_percent` int(11) DEFAULT NULL,
  `rmm_ram_percent` int(11) DEFAULT NULL,
  `rmm_disk_percent` int(11) DEFAULT NULL,
  `rmm_needs_reboot` tinyint(1) DEFAULT 0,
  `rmm_last_boot` datetime DEFAULT NULL,
  `rmm_maintenance_mode` tinyint(1) DEFAULT 0,
  `rmm_health_updated_at` datetime DEFAULT NULL,
  `rmm_patches_pending` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_integration` (`asset_id`,`integration_id`),
  KEY `tactical_agent_id` (`tactical_agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_sync_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_sync_state` (
  `asset_id` int(11) NOT NULL,
  `state_json` text DEFAULT NULL,
  `state_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_tags` (
  `asset_tag_asset_id` int(11) NOT NULL,
  `asset_tag_tag_id` int(11) NOT NULL,
  PRIMARY KEY (`asset_tag_asset_id`,`asset_tag_tag_id`),
  KEY `fk_tag` (`asset_tag_tag_id`),
  CONSTRAINT `fk_asset` FOREIGN KEY (`asset_tag_asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tag` FOREIGN KEY (`asset_tag_tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_vendors` (
  `asset_id` int(11) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `vendor_role` enum('support','reseller','manufacturer') NOT NULL DEFAULT 'support',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`asset_id`,`vendor_id`,`vendor_role`),
  KEY `idx_asset_vendors_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assets` (
  `asset_id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_type` varchar(200) NOT NULL,
  `asset_name` varchar(200) NOT NULL,
  `asset_tag` varchar(100) DEFAULT NULL,
  `asset_description` varchar(255) DEFAULT NULL,
  `asset_make` varchar(200) NOT NULL,
  `asset_model` varchar(200) DEFAULT NULL,
  `asset_serial` varchar(200) DEFAULT NULL,
  `asset_os` varchar(200) DEFAULT NULL,
  `asset_cpu` varchar(300) DEFAULT NULL,
  `asset_ram` varchar(50) DEFAULT NULL,
  `asset_uri` varchar(500) DEFAULT NULL,
  `asset_uri_2` varchar(500) DEFAULT NULL,
  `asset_uri_client` varchar(500) DEFAULT NULL,
  `asset_anydesk_id` varchar(50) DEFAULT NULL,
  `asset_status` varchar(200) DEFAULT NULL,
  `asset_purchase_reference` varchar(200) DEFAULT NULL,
  `asset_purchase_date` date DEFAULT NULL,
  `asset_warranty_expire` date DEFAULT NULL,
  `asset_install_date` date DEFAULT NULL,
  `asset_photo` varchar(200) DEFAULT NULL,
  `asset_physical_location` varchar(200) DEFAULT NULL,
  `asset_notes` text DEFAULT NULL,
  `asset_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `asset_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `asset_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `asset_archived_at` datetime DEFAULT NULL,
  `asset_trashed_at` datetime DEFAULT NULL,
  `asset_lc_wait` varchar(255) DEFAULT NULL,
  `asset_lc_wait_at` datetime DEFAULT NULL,
  `asset_accessed_at` datetime DEFAULT NULL,
  `asset_vendor_id` int(11) NOT NULL DEFAULT 0,
  `asset_location_id` int(11) NOT NULL DEFAULT 0,
  `asset_contact_id` int(11) NOT NULL DEFAULT 0,
  `asset_client_id` int(11) NOT NULL DEFAULT 0,
  `asset_public_ip` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`asset_id`),
  KEY `idx_assets_client_archived` (`asset_client_id`,`asset_archived_at`),
  KEY `idx_assets_trashed` (`asset_trashed_at`),
  KEY `idx_assets_archived` (`asset_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
--
-- RivetCore migration 0048_audit_hash_chain (1.0.0-rc.57): audit_events.prev_hash/row_hash (above) and the two chain tables. Nothing is chained until the
-- edition wires an AuditChainWriter; the head row is the genesis anchor Migration0048AuditHashChain inserts.
--

DROP TABLE IF EXISTS `audit_chain_head`;
CREATE TABLE `audit_chain_head` (
  `id` tinyint(4) NOT NULL,
  `head_audit_id` int(11) DEFAULT NULL,
  `head_hash` char(64) NOT NULL,
  `hash_mode` varchar(8) NOT NULL DEFAULT '',
  `key_fp` varchar(16) NOT NULL DEFAULT '',
  `updated_at` datetime DEFAULT NULL,
  `chain_start_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
INSERT IGNORE INTO `audit_chain_head` (`id`, `head_hash`) VALUES (1, '0000000000000000000000000000000000000000000000000000000000000000');

DROP TABLE IF EXISTS `audit_chain_checkpoint`;
CREATE TABLE `audit_chain_checkpoint` (
  `checkpoint_id` int(11) NOT NULL AUTO_INCREMENT,
  `anchor_hash` char(64) NOT NULL,
  `rows_pruned` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`checkpoint_id`),
  KEY `idx_audit_chain_checkpoint_anchor` (`anchor_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

DROP TABLE IF EXISTS `audit_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_events` (
  `audit_id` int(11) NOT NULL AUTO_INCREMENT,
  `event_type` varchar(100) NOT NULL,
  `actor_user_id` int(11) DEFAULT NULL,
  `entity_type` varchar(100) DEFAULT NULL,
  `entity_id` varchar(64) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `summary` varchar(500) DEFAULT NULL,
  `metadata_json` text DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `request_id` varchar(64) DEFAULT NULL,
  `prev_hash` char(64) DEFAULT NULL,
  `row_hash` char(64) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_events_type_created` (`event_type`,`created_at`),
  KEY `idx_audit_events_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_events_actor` (`actor_user_id`),
  KEY `idx_audit_events_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auth_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_logs` (
  `auth_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `auth_log_status` tinyint(1) NOT NULL,
  `auth_log_details` varchar(200) DEFAULT NULL,
  `auth_log_ip` varchar(200) DEFAULT NULL,
  `auth_log_user_agent` varchar(250) DEFAULT NULL,
  `auth_log_user_id` int(11) NOT NULL DEFAULT 0,
  `auth_log_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`auth_log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `automation_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `automation_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `trigger_event` varchar(150) NOT NULL,
  `condition_json` text DEFAULT NULL,
  `action_type` enum('create_ticket','send_webhook','notify_user') NOT NULL,
  `action_config_json` text DEFAULT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rule_id`),
  KEY `idx_automation_rules_trigger` (`trigger_event`,`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `backup_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backup_runs` (
  `run_id` int(11) NOT NULL AUTO_INCREMENT,
  `run_kind` varchar(20) NOT NULL DEFAULT 'app_manual',
  `run_started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `run_finished_at` datetime DEFAULT NULL,
  `run_file` varchar(255) DEFAULT NULL,
  `run_size` bigint(20) unsigned DEFAULT NULL,
  `run_sha256` char(64) DEFAULT NULL,
  `run_ok` tinyint(1) NOT NULL DEFAULT 0,
  `run_error` text DEFAULT NULL,
  `run_offsite_result` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`run_id`),
  KEY `idx_backup_runs_started` (`run_started_at`),
  KEY `idx_backup_runs_ok` (`run_ok`,`run_finished_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `budget`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `budget` (
  `budget_id` int(11) NOT NULL AUTO_INCREMENT,
  `budget_month` tinyint(4) NOT NULL,
  `budget_year` int(11) NOT NULL,
  `budget_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `budget_description` varchar(255) DEFAULT NULL,
  `budget_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `budget_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `budget_category_id` int(11) NOT NULL,
  PRIMARY KEY (`budget_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_event_attendees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_event_attendees` (
  `attendee_id` int(11) NOT NULL AUTO_INCREMENT,
  `attendee_name` varchar(200) DEFAULT NULL,
  `attendee_email` varchar(200) DEFAULT NULL,
  `attendee_invitation_status` tinyint(1) NOT NULL DEFAULT 0,
  `attendee_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `attendee_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `attendee_archived_at` datetime DEFAULT NULL,
  `attendee_contact_id` int(11) NOT NULL DEFAULT 0,
  `attendee_event_id` int(11) NOT NULL,
  PRIMARY KEY (`attendee_id`),
  KEY `attendee_event_id` (`attendee_event_id`),
  CONSTRAINT `calendar_event_attendees_ibfk_1` FOREIGN KEY (`attendee_event_id`) REFERENCES `calendar_events` (`event_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_events` (
  `event_id` int(11) NOT NULL AUTO_INCREMENT,
  `event_title` varchar(200) NOT NULL,
  `event_location` text DEFAULT NULL,
  `event_description` longtext DEFAULT NULL,
  `event_start` datetime NOT NULL,
  `event_end` datetime DEFAULT NULL,
  `event_repeat` varchar(200) DEFAULT NULL,
  `event_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `event_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `event_archived_at` datetime DEFAULT NULL,
  `event_client_id` int(11) NOT NULL DEFAULT 0,
  `event_location_id` int(11) NOT NULL DEFAULT 0,
  `event_calendar_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`event_id`),
  KEY `event_calendar_id` (`event_calendar_id`),
  CONSTRAINT `calendar_events_ibfk_1` FOREIGN KEY (`event_calendar_id`) REFERENCES `calendars` (`calendar_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendars`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendars` (
  `calendar_id` int(11) NOT NULL AUTO_INCREMENT,
  `calendar_name` varchar(200) NOT NULL,
  `calendar_color` varchar(200) NOT NULL,
  `calendar_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `calendar_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `calendar_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `canned_responses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `canned_responses` (
  `canned_response_id` int(11) NOT NULL AUTO_INCREMENT,
  `canned_response_name` varchar(255) NOT NULL,
  `canned_response_message` mediumtext NOT NULL,
  `canned_response_created_at` datetime DEFAULT current_timestamp(),
  `canned_response_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `canned_response_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`canned_response_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(200) NOT NULL,
  `category_description` varchar(255) DEFAULT NULL,
  `category_type` varchar(200) NOT NULL,
  `category_color` varchar(200) DEFAULT NULL,
  `category_icon` varchar(200) DEFAULT NULL,
  `category_order` int(11) NOT NULL DEFAULT 0,
  `category_parent` int(11) DEFAULT 0,
  `category_required_skill_tag_id` int(11) DEFAULT NULL,
  `category_sla_exempt` tinyint(1) NOT NULL DEFAULT 0,
  `category_non_billable` tinyint(1) NOT NULL DEFAULT 0,
  `category_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `category_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `category_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `certificate_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificate_history` (
  `certificate_history_id` int(11) NOT NULL AUTO_INCREMENT,
  `certificate_history_column` varchar(200) NOT NULL,
  `certificate_history_old_value` text NOT NULL,
  `certificate_history_new_value` text NOT NULL,
  `certificate_history_certificate_id` int(11) NOT NULL,
  `certificate_history_modified_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`certificate_history_id`),
  KEY `certificate_history_certificate_id` (`certificate_history_certificate_id`),
  CONSTRAINT `certificate_history_ibfk_1` FOREIGN KEY (`certificate_history_certificate_id`) REFERENCES `certificates` (`certificate_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `certificates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `certificates` (
  `certificate_id` int(11) NOT NULL AUTO_INCREMENT,
  `certificate_name` varchar(200) NOT NULL,
  `certificate_description` mediumtext DEFAULT NULL,
  `certificate_domain` varchar(200) DEFAULT NULL,
  `certificate_issued_by` varchar(200) NOT NULL,
  `certificate_expire` date DEFAULT NULL,
  `certificate_public_key` mediumtext DEFAULT NULL,
  `certificate_notes` mediumtext DEFAULT NULL,
  `certificate_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `certificate_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `certificate_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `certificate_archived_at` datetime DEFAULT NULL,
  `certificate_accessed_at` datetime DEFAULT NULL,
  `certificate_domain_id` int(11) NOT NULL DEFAULT 0,
  `certificate_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`certificate_id`),
  KEY `idx_certificates_client_archived_expire` (`certificate_client_id`,`certificate_archived_at`,`certificate_expire`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `changes` (
  `change_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `reason` text DEFAULT NULL,
  `impact` text DEFAULT NULL,
  `risk` enum('low','medium','high') NOT NULL DEFAULT 'low',
  `implementation_plan` text DEFAULT NULL,
  `rollback_plan` text DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `status` enum('draft','awaiting_approval','approved','scheduled','in_progress','successful','failed','rolled_back','cancelled') NOT NULL DEFAULT 'draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `client_id` int(11) NOT NULL DEFAULT 0,
  `requires_client_approval` tinyint(1) NOT NULL DEFAULT 0,
  `client_decision` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `client_decided_at` datetime DEFAULT NULL,
  `client_approval_requested_at` datetime DEFAULT NULL,
  `client_rejected_at` datetime DEFAULT NULL,
  `url_key` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`change_id`),
  KEY `idx_changes_status` (`status`),
  KEY `idx_changes_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `client_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `client_notes` (
  `client_note_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_note_type` varchar(200) NOT NULL,
  `client_note` text DEFAULT NULL,
  `client_note_created_by` int(11) NOT NULL,
  `client_note_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `client_note_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `client_note_archived_at` datetime DEFAULT NULL,
  `client_note_client_id` int(11) NOT NULL,
  PRIMARY KEY (`client_note_id`),
  KEY `client_note_client_id` (`client_note_client_id`),
  CONSTRAINT `client_notes_ibfk_1` FOREIGN KEY (`client_note_client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `client_payment_provider`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `client_payment_provider` (
  `client_id` int(11) NOT NULL,
  `payment_provider_id` int(11) NOT NULL,
  `payment_provider_client` varchar(200) NOT NULL,
  `client_payment_provider_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`client_id`,`payment_provider_id`),
  KEY `payment_provider_id` (`payment_provider_id`),
  CONSTRAINT `client_payment_provider_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  CONSTRAINT `client_payment_provider_ibfk_2` FOREIGN KEY (`payment_provider_id`) REFERENCES `payment_providers` (`payment_provider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `client_saved_payment_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `client_saved_payment_methods` (
  `saved_payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `saved_payment_provider_method` varchar(200) NOT NULL,
  `saved_payment_description` varchar(200) DEFAULT NULL,
  `saved_payment_client_id` int(11) NOT NULL,
  `saved_payment_provider_id` int(11) NOT NULL,
  `saved_payment_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `saved_payment_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `saved_payment_type` varchar(20) DEFAULT 'card',
  PRIMARY KEY (`saved_payment_id`),
  KEY `saved_payment_client_id` (`saved_payment_client_id`),
  KEY `saved_payment_provider_id` (`saved_payment_provider_id`),
  CONSTRAINT `client_saved_payment_methods_ibfk_1` FOREIGN KEY (`saved_payment_client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  CONSTRAINT `client_saved_payment_methods_ibfk_2` FOREIGN KEY (`saved_payment_provider_id`) REFERENCES `payment_providers` (`payment_provider_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `client_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `client_tags` (
  `client_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  PRIMARY KEY (`client_id`,`tag_id`),
  KEY `tag_id` (`tag_id`),
  CONSTRAINT `client_tags_ibfk_1` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON DELETE CASCADE,
  CONSTRAINT `client_tags_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clients` (
  `client_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_lead` tinyint(1) NOT NULL DEFAULT 0,
  `client_name` varchar(200) NOT NULL,
  `client_type` varchar(200) DEFAULT NULL,
  `client_website` varchar(200) DEFAULT NULL,
  `client_referral` varchar(200) DEFAULT NULL,
  `client_rate` decimal(15,2) DEFAULT NULL,
  `client_currency_code` varchar(200) NOT NULL,
  `client_net_terms` int(10) NOT NULL,
  `client_tax_id_number` varchar(255) DEFAULT NULL,
  `client_abbreviation` varchar(10) DEFAULT NULL,
  `client_notes` text DEFAULT NULL,
  `client_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `client_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `client_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `client_archived_at` datetime DEFAULT NULL,
  `client_accessed_at` datetime DEFAULT NULL,
  `client_ai_opt_out` tinyint(1) NOT NULL DEFAULT 0,
  `client_lead_source` varchar(60) DEFAULT NULL,
  `client_lead_status` varchar(40) DEFAULT NULL,
  `client_lead_owner` int(11) DEFAULT NULL,
  `client_lead_score` int(11) DEFAULT NULL,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `comet_backup_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `comet_backup_alerts` (
  `alert_id` int(11) NOT NULL AUTO_INCREMENT,
  `alert_comet_username` varchar(200) NOT NULL,
  `alert_device_name` varchar(200) NOT NULL,
  `alert_type` enum('failed','missed') NOT NULL DEFAULT 'failed',
  `alert_severity` varchar(20) NOT NULL DEFAULT 'critical',
  `alert_message` text DEFAULT NULL,
  `alert_client_id` int(11) DEFAULT NULL,
  `alert_ticket_id` int(11) NOT NULL,
  `alert_status` varchar(20) NOT NULL DEFAULT 'new',
  `alert_acknowledged_by` int(11) DEFAULT NULL,
  `alert_acknowledged_at` datetime DEFAULT NULL,
  `alert_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `alert_resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`alert_id`),
  KEY `alert_lookup` (`alert_comet_username`,`alert_device_name`,`alert_resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `comet_client_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `comet_client_map` (
  `map_id` int(11) NOT NULL AUTO_INCREMENT,
  `map_client_id` int(11) NOT NULL,
  `map_comet_username` varchar(200) NOT NULL,
  `map_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`map_id`),
  UNIQUE KEY `map_client_id` (`map_client_id`),
  KEY `map_comet_username` (`map_comet_username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `comet_session_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `comet_session_cache` (
  `id` tinyint(1) NOT NULL,
  `config_value` varchar(500) NOT NULL DEFAULT '',
  `config_expires` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `companies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `companies` (
  `company_id` int(11) NOT NULL AUTO_INCREMENT,
  `company_name` varchar(200) NOT NULL,
  `company_address` varchar(200) DEFAULT NULL,
  `company_city` varchar(200) DEFAULT NULL,
  `company_state` varchar(200) DEFAULT NULL,
  `company_zip` varchar(200) DEFAULT NULL,
  `company_country` varchar(200) DEFAULT NULL,
  `company_phone_country_code` varchar(10) DEFAULT NULL,
  `company_phone` varchar(200) DEFAULT NULL,
  `company_email` varchar(200) DEFAULT NULL,
  `company_website` varchar(200) DEFAULT NULL,
  `company_logo` varchar(250) DEFAULT NULL,
  `company_locale` varchar(200) DEFAULT NULL,
  `company_currency` varchar(200) DEFAULT 'USD',
  `company_tax_id` varchar(200) DEFAULT NULL,
  `company_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `company_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_attestations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_attestations` (
  `attestation_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` varchar(64) NOT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewer_name` varchar(200) NOT NULL,
  `reviewed_on` date NOT NULL,
  `next_due_on` date DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `subject_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`attestation_id`),
  KEY `idx_compliance_attest_item` (`item_id`,`attestation_id`),
  KEY `idx_compliance_attestations_subject` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_profile_requirements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_profile_requirements` (
  `requirement_id` int(11) NOT NULL AUTO_INCREMENT,
  `version_id` int(11) NOT NULL,
  `req_type` varchar(40) NOT NULL,
  `data_class` varchar(40) NOT NULL,
  `value_int` int(11) NOT NULL,
  `note` varchar(300) DEFAULT NULL,
  PRIMARY KEY (`requirement_id`),
  UNIQUE KEY `uq_compliance_profile_requirements` (`version_id`,`req_type`,`data_class`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_profile_selection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_profile_selection` (
  `selection_id` tinyint(4) NOT NULL,
  `profile_key` varchar(48) NOT NULL,
  `selected_by` int(11) DEFAULT NULL,
  `selected_by_name` varchar(200) NOT NULL,
  `selected_at` datetime NOT NULL,
  PRIMARY KEY (`selection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_profile_selection_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_profile_selection_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `profile_key` varchar(48) DEFAULT NULL,
  `profile_version` int(11) DEFAULT NULL,
  `action` varchar(10) NOT NULL,
  `by_user` int(11) DEFAULT NULL,
  `by_name` varchar(200) NOT NULL,
  `at` datetime NOT NULL,
  PRIMARY KEY (`log_id`),
  KEY `idx_compliance_selection_log_key` (`profile_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_profile_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_profile_versions` (
  `version_id` int(11) NOT NULL AUTO_INCREMENT,
  `profile_id` int(11) NOT NULL,
  `version` int(11) NOT NULL,
  `label` varchar(120) NOT NULL,
  `description` text DEFAULT NULL,
  `content_hash` char(64) NOT NULL,
  `change_note` varchar(300) DEFAULT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `changed_by_name` varchar(200) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`version_id`),
  UNIQUE KEY `uq_compliance_profile_versions` (`profile_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_profiles` (
  `profile_id` int(11) NOT NULL AUTO_INCREMENT,
  `profile_key` varchar(48) NOT NULL,
  `based_on` varchar(48) DEFAULT NULL,
  `current_version` int(11) NOT NULL,
  `status` varchar(10) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`profile_id`),
  UNIQUE KEY `uq_compliance_profiles_key` (`profile_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_responsibilities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_responsibilities` (
  `assign_key` varchar(120) NOT NULL,
  `party_ref` int(11) DEFAULT NULL,
  `party_name` varchar(200) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`assign_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_restore_tests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_restore_tests` (
  `test_id` int(11) NOT NULL AUTO_INCREMENT,
  `tested_at` datetime NOT NULL,
  `recorded_at` datetime NOT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `recorded_by_name` varchar(200) NOT NULL,
  `result` varchar(10) NOT NULL,
  `stores` varchar(80) NOT NULL,
  `data_store` varchar(10) NOT NULL,
  `backup_taken_at` datetime DEFAULT NULL,
  `duration_s` int(11) DEFAULT NULL,
  `counts_json` longtext DEFAULT NULL,
  `verify_json` longtext DEFAULT NULL,
  `note` text DEFAULT NULL,
  PRIMARY KEY (`test_id`),
  KEY `idx_compliance_restore_tests_at` (`tested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_shared_report`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_shared_report` (
  `shared_id` tinyint(4) NOT NULL,
  `snapshot_id` int(11) NOT NULL,
  `note` text DEFAULT NULL,
  `published_by` int(11) DEFAULT NULL,
  `published_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`shared_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_snapshots` (
  `snapshot_id` int(11) NOT NULL AUTO_INCREMENT,
  `taken_at` datetime NOT NULL DEFAULT current_timestamp(),
  `taken_by` int(11) DEFAULT NULL,
  `trigger_type` varchar(20) NOT NULL DEFAULT 'manual',
  `app_version` varchar(40) DEFAULT NULL,
  `summary_json` longtext DEFAULT NULL,
  `results_json` longtext DEFAULT NULL,
  `subject_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`snapshot_id`),
  KEY `idx_compliance_snapshots_taken` (`taken_at`),
  KEY `idx_compliance_snapshots_subject` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `compliance_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `compliance_subjects` (
  `subject_id` int(11) NOT NULL,
  `frameworks` varchar(100) NOT NULL DEFAULT '',
  `shared_snapshot_id` int(11) DEFAULT NULL,
  `shared_note` text DEFAULT NULL,
  `shared_by` int(11) DEFAULT NULL,
  `shared_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_assets` (
  `contact_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `contact_assets_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_assets_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_assets_ibfk_3` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_assets_ibfk_4` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_credentials` (
  `contact_id` int(11) NOT NULL,
  `credential_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_id`,`credential_id`),
  KEY `credential_id` (`credential_id`),
  CONSTRAINT `contact_credentials_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_credentials_ibfk_2` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_documents` (
  `contact_id` int(11) NOT NULL,
  `document_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_id`,`document_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `contact_documents_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_documents_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_files` (
  `contact_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `contact_files_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_notes` (
  `contact_note_id` int(11) NOT NULL AUTO_INCREMENT,
  `contact_note_type` varchar(200) NOT NULL,
  `contact_note` text DEFAULT NULL,
  `contact_note_created_by` int(11) NOT NULL,
  `contact_note_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `contact_note_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `contact_note_archived_at` datetime DEFAULT NULL,
  `contact_note_contact_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_note_id`),
  KEY `contact_note_contact_id` (`contact_note_contact_id`),
  CONSTRAINT `contact_notes_ibfk_1` FOREIGN KEY (`contact_note_contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contact_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_tags` (
  `contact_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  PRIMARY KEY (`contact_id`,`tag_id`),
  KEY `tag_id` (`tag_id`),
  CONSTRAINT `contact_tags_ibfk_1` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE,
  CONSTRAINT `contact_tags_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contacts` (
  `contact_id` int(11) NOT NULL AUTO_INCREMENT,
  `contact_name` varchar(200) NOT NULL,
  `contact_title` varchar(200) DEFAULT NULL,
  `contact_email` varchar(200) DEFAULT NULL,
  `contact_phone_country_code` varchar(10) DEFAULT NULL,
  `contact_phone` varchar(200) DEFAULT NULL,
  `contact_extension` varchar(200) DEFAULT NULL,
  `contact_mobile_country_code` varchar(10) DEFAULT NULL,
  `contact_mobile` varchar(200) DEFAULT NULL,
  `contact_photo` varchar(200) DEFAULT NULL,
  `contact_pin` varchar(255) DEFAULT NULL,
  `contact_notes` text DEFAULT NULL,
  `contact_primary` tinyint(1) NOT NULL DEFAULT 0,
  `contact_important` tinyint(1) NOT NULL DEFAULT 0,
  `contact_billing` tinyint(1) DEFAULT 0,
  `contact_technical` tinyint(1) DEFAULT 0,
  `contact_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `contact_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `contact_archived_at` datetime DEFAULT NULL,
  `contact_accessed_at` datetime DEFAULT NULL,
  `contact_location_id` int(11) NOT NULL DEFAULT 0,
  `contact_vendor_id` int(11) NOT NULL DEFAULT 0,
  `contact_user_id` int(11) NOT NULL DEFAULT 0,
  `contact_department` varchar(200) DEFAULT NULL,
  `contact_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`contact_id`),
  KEY `idx_contacts_client_archived` (`contact_client_id`,`contact_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contract_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contract_documents` (
  `doc_id` int(11) NOT NULL AUTO_INCREMENT,
  `doc_contract_id` int(11) NOT NULL,
  `doc_filename` varchar(500) NOT NULL,
  `doc_original_name` varchar(500) NOT NULL,
  `doc_mime_type` varchar(100) NOT NULL DEFAULT 'application/octet-stream',
  `doc_size` int(11) NOT NULL DEFAULT 0,
  `doc_uploaded_by` int(11) NOT NULL DEFAULT 0,
  `doc_uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`doc_id`),
  KEY `doc_contract_id` (`doc_contract_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contract_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contract_templates` (
  `contract_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `contract_template_name` varchar(255) NOT NULL,
  `contract_template_description` text DEFAULT NULL,
  `contract_template_type` varchar(50) DEFAULT NULL,
  `contract_template_sla_low_response_time` int(11) DEFAULT NULL,
  `contract_template_sla_low_resolution_time` int(11) DEFAULT NULL,
  `contract_template_sla_medium_response_time` int(11) DEFAULT NULL,
  `contract_template_sla_medium_resolution_time` int(11) DEFAULT NULL,
  `contract_template_sla_high_response_time` int(11) DEFAULT NULL,
  `contract_template_sla_high_resolution_time` int(11) DEFAULT NULL,
  `contract_template_rate_standard` decimal(10,2) DEFAULT NULL,
  `contract_template_rate_after_hours` decimal(10,2) DEFAULT NULL,
  `contract_template_net_terms` varchar(50) DEFAULT NULL,
  `contract_template_support_hours` varchar(100) DEFAULT NULL,
  `contract_template_renewal_frequency` varchar(50) DEFAULT NULL,
  `contract_template_details` text DEFAULT NULL,
  `contract_template_created_at` datetime DEFAULT current_timestamp(),
  `contract_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `contract_template_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`contract_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contracts` (
  `contract_id` int(11) NOT NULL AUTO_INCREMENT,
  `contract_name` varchar(255) NOT NULL,
  `contract_status` varchar(50) NOT NULL,
  `contract_type` varchar(50) NOT NULL,
  `contract_sla_low_response_time` int(11) DEFAULT NULL,
  `contract_sla_low_resolution_time` int(11) DEFAULT NULL,
  `contract_sla_medium_response_time` int(11) DEFAULT NULL,
  `contract_sla_medium_resolution_time` int(11) DEFAULT NULL,
  `contract_sla_high_response_time` int(11) DEFAULT NULL,
  `contract_sla_high_resolution_time` int(11) DEFAULT NULL,
  `contract_details` text DEFAULT NULL,
  `contract_client_id` int(11) DEFAULT NULL,
  `contract_client_name` varchar(255) DEFAULT NULL,
  `contract_client_address` text DEFAULT NULL,
  `contract_client_email` varchar(255) DEFAULT NULL,
  `contract_client_phone` varchar(100) DEFAULT NULL,
  `contract_contact_name` varchar(255) DEFAULT NULL,
  `contract_contact_signature` text DEFAULT NULL,
  `contract_contact_signature_date` datetime DEFAULT NULL,
  `contract_agent_name` varchar(255) DEFAULT NULL,
  `contract_agent_signature` text DEFAULT NULL,
  `contract_agent_signature_date` datetime DEFAULT NULL,
  `contract_rate_standard` decimal(10,2) DEFAULT NULL,
  `contract_rate_after_hours` decimal(10,2) DEFAULT NULL,
  `contract_net_terms` varchar(50) DEFAULT NULL,
  `contract_support_hours` varchar(100) DEFAULT NULL,
  `contract_support_hours_included_remote` decimal(6,2) DEFAULT NULL,
  `contract_support_hours_included_onsite` decimal(6,2) DEFAULT NULL,
  `contract_start_date` date DEFAULT NULL,
  `contract_end_date` date DEFAULT NULL,
  `contract_renewal_frequency` varchar(50) DEFAULT NULL,
  `contract_created_at` datetime DEFAULT current_timestamp(),
  `contract_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `contract_archived_at` datetime DEFAULT NULL,
  `contract_renewal_date` date DEFAULT NULL,
  `contract_value` decimal(10,2) DEFAULT NULL,
  `contract_created_by` int(11) NOT NULL DEFAULT 0,
  `contract_support_issues_included_remote` int(11) DEFAULT NULL,
  `contract_support_issues_included_onsite` int(11) DEFAULT NULL,
  PRIMARY KEY (`contract_id`),
  KEY `contract_client_id` (`contract_client_id`),
  CONSTRAINT `contracts_ibfk_1` FOREIGN KEY (`contract_client_id`) REFERENCES `clients` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credential_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credential_history` (
  `history_id` int(11) NOT NULL AUTO_INCREMENT,
  `history_credential_id` int(11) NOT NULL,
  `history_user_id` int(11) NOT NULL DEFAULT 0,
  `history_user_name` varchar(200) NOT NULL DEFAULT '',
  `history_field` varchar(100) NOT NULL,
  `history_old_value` text DEFAULT NULL,
  `history_new_value` text DEFAULT NULL,
  `history_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`history_id`),
  KEY `history_credential_id` (`history_credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credential_restore_staging`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credential_restore_staging` (
  `credential_id` int(11) NOT NULL AUTO_INCREMENT,
  `credential_name` varchar(200) NOT NULL,
  `credential_description` varchar(500) DEFAULT NULL,
  `credential_category` varchar(200) DEFAULT NULL,
  `credential_uri` varchar(500) DEFAULT NULL,
  `credential_uri_2` varchar(500) DEFAULT NULL,
  `credential_username` text DEFAULT NULL,
  `credential_password` varbinary(2048) DEFAULT NULL,
  `credential_otp_secret` varchar(200) DEFAULT NULL,
  `credential_note` text DEFAULT NULL,
  `credential_important` tinyint(1) NOT NULL DEFAULT 0,
  `credential_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `credential_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `credential_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `credential_archived_at` datetime DEFAULT NULL,
  `credential_accessed_at` datetime DEFAULT NULL,
  `credential_password_changed_at` datetime DEFAULT current_timestamp(),
  `credential_folder_id` int(11) NOT NULL DEFAULT 0,
  `credential_contact_id` int(11) NOT NULL DEFAULT 0,
  `credential_asset_id` int(11) NOT NULL DEFAULT 0,
  `credential_vendor_id` int(11) NOT NULL DEFAULT 0,
  `credential_software_id` int(11) NOT NULL DEFAULT 0,
  `credential_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credential_restore_staging_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credential_restore_staging_clients` (
  `client_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_lead` tinyint(1) NOT NULL DEFAULT 0,
  `client_name` varchar(200) NOT NULL,
  `client_type` varchar(200) DEFAULT NULL,
  `client_website` varchar(200) DEFAULT NULL,
  `client_referral` varchar(200) DEFAULT NULL,
  `client_rate` decimal(15,2) DEFAULT NULL,
  `client_currency_code` varchar(200) NOT NULL,
  `client_net_terms` int(10) NOT NULL,
  `client_tax_id_number` varchar(255) DEFAULT NULL,
  `client_abbreviation` varchar(10) DEFAULT NULL,
  `client_notes` text DEFAULT NULL,
  `client_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `client_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `client_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `client_archived_at` datetime DEFAULT NULL,
  `client_accessed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credential_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credential_tags` (
  `credential_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  PRIMARY KEY (`credential_id`,`tag_id`),
  KEY `tag_id` (`tag_id`),
  CONSTRAINT `credential_tags_ibfk_1` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE,
  CONSTRAINT `credential_tags_ibfk_2` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credentials` (
  `credential_id` int(11) NOT NULL AUTO_INCREMENT,
  `credential_name` varchar(200) NOT NULL,
  `credential_description` varchar(500) DEFAULT NULL,
  `credential_category` varchar(200) DEFAULT NULL,
  `credential_uri` varchar(500) DEFAULT NULL,
  `credential_uri_2` varchar(500) DEFAULT NULL,
  `credential_username` text DEFAULT NULL,
  `credential_password` varbinary(2048) DEFAULT NULL,
  `credential_otp_secret` text DEFAULT NULL,
  `credential_note` text DEFAULT NULL,
  `credential_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `credential_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `credential_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `credential_archived_at` datetime DEFAULT NULL,
  `credential_accessed_at` datetime DEFAULT NULL,
  `credential_password_changed_at` datetime DEFAULT current_timestamp(),
  `credential_rotation_due_at` date DEFAULT NULL,
  `credential_folder_id` int(11) NOT NULL DEFAULT 0,
  `credential_important` tinyint(1) NOT NULL DEFAULT 0,
  `credential_vendor_id` int(11) NOT NULL DEFAULT 0,
  `credential_software_id` int(11) NOT NULL DEFAULT 0,
  `credential_contact_id` int(11) NOT NULL DEFAULT 0,
  `credential_asset_id` int(11) NOT NULL DEFAULT 0,
  `credential_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`credential_id`),
  KEY `idx_credentials_client_archived` (`credential_client_id`,`credential_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `credits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `credits` (
  `credit_id` int(11) NOT NULL AUTO_INCREMENT,
  `credit_amount` decimal(15,2) NOT NULL,
  `credit_type` enum('prepaid','manual','refund','promotion','usage') NOT NULL DEFAULT 'manual',
  `credit_note` text DEFAULT NULL,
  `credit_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `credit_created_by` int(11) NOT NULL,
  `credit_expire_at` date DEFAULT NULL,
  `credit_invoice_id` int(11) DEFAULT NULL,
  `credit_client_id` int(11) NOT NULL,
  PRIMARY KEY (`credit_id`),
  KEY `credit_client_id` (`credit_client_id`),
  KEY `credit_invoice_id` (`credit_invoice_id`),
  KEY `credit_created_at` (`credit_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `crm_activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_activities` (
  `activity_id` int(11) NOT NULL AUTO_INCREMENT,
  `activity_type` varchar(20) NOT NULL,
  `activity_subject` varchar(255) DEFAULT NULL,
  `activity_body` text DEFAULT NULL,
  `activity_related_type` varchar(12) NOT NULL,
  `activity_related_id` int(11) NOT NULL,
  `activity_at` datetime DEFAULT current_timestamp(),
  `activity_due_at` datetime DEFAULT NULL,
  `activity_reminder_at` datetime DEFAULT NULL,
  `activity_completed` tinyint(4) DEFAULT 0,
  `activity_owner` int(11) DEFAULT NULL,
  `activity_created_at` datetime DEFAULT current_timestamp(),
  `activity_reminded_at` datetime DEFAULT NULL,
  PRIMARY KEY (`activity_id`),
  KEY `activity_related` (`activity_related_type`,`activity_related_id`),
  KEY `activity_reminder` (`activity_reminder_at`,`activity_completed`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `crm_campaign_recipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_campaign_recipients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_id` int(11) DEFAULT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `sent` tinyint(4) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `campaign_id` (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `crm_campaigns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_campaigns` (
  `campaign_id` int(11) NOT NULL AUTO_INCREMENT,
  `campaign_name` varchar(150) DEFAULT NULL,
  `campaign_segment_id` int(11) DEFAULT NULL,
  `campaign_subject` varchar(255) DEFAULT NULL,
  `campaign_body` mediumtext DEFAULT NULL,
  `campaign_status` varchar(20) DEFAULT 'draft',
  `campaign_sent_at` datetime DEFAULT NULL,
  `campaign_created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`campaign_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `crm_segments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `crm_segments` (
  `segment_id` int(11) NOT NULL AUTO_INCREMENT,
  `segment_name` varchar(150) DEFAULT NULL,
  `segment_criteria_json` text DEFAULT NULL,
  `segment_created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`segment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `custom_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `custom_fields` (
  `custom_field_id` int(11) NOT NULL AUTO_INCREMENT,
  `custom_field_table` varchar(255) NOT NULL,
  `custom_field_label` varchar(255) NOT NULL,
  `custom_field_type` varchar(255) NOT NULL DEFAULT 'text',
  `custom_field_location` int(11) NOT NULL DEFAULT 0,
  `custom_field_order` int(11) NOT NULL DEFAULT 999,
  PRIMARY KEY (`custom_field_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `custom_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `custom_links` (
  `custom_link_id` int(11) NOT NULL AUTO_INCREMENT,
  `custom_link_name` varchar(200) NOT NULL,
  `custom_link_description` text DEFAULT NULL,
  `custom_link_uri` varchar(500) NOT NULL,
  `custom_link_new_tab` tinyint(1) NOT NULL DEFAULT 0,
  `custom_link_icon` varchar(200) DEFAULT NULL,
  `custom_link_location` int(11) NOT NULL DEFAULT 1,
  `custom_link_order` int(11) NOT NULL DEFAULT 0,
  `custom_link_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `custom_link_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `custom_link_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`custom_link_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `custom_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `custom_values` (
  `custom_value_id` int(11) NOT NULL AUTO_INCREMENT,
  `custom_value_value` mediumtext NOT NULL,
  `custom_value_field` int(11) NOT NULL,
  PRIMARY KEY (`custom_value_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `discount_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `discount_codes` (
  `discount_code_id` int(11) NOT NULL AUTO_INCREMENT,
  `discount_code_description` varchar(250) DEFAULT NULL,
  `discount_code_amount` decimal(15,2) NOT NULL,
  `discount_code` varchar(200) NOT NULL,
  `discount_code_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `discount_code_created_by` int(11) NOT NULL,
  `discount_code_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `discount_code_archived_at` datetime DEFAULT NULL,
  `discount_code_expire_at` date DEFAULT NULL,
  PRIMARY KEY (`discount_code_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_template_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_template_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `template_id` bigint(20) unsigned NOT NULL,
  `version_no` int(10) unsigned NOT NULL,
  `state` varchar(10) NOT NULL DEFAULT 'draft',
  `source` varchar(10) NOT NULL DEFAULT 'custom',
  `body` mediumtext NOT NULL,
  `meta_json` text DEFAULT NULL,
  `content_hash` char(64) NOT NULL,
  `based_on_version_id` bigint(20) unsigned DEFAULT NULL,
  `change_note` varchar(255) DEFAULT NULL,
  `author_user_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `published_at` datetime DEFAULT NULL,
  `published_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_doc_version_no` (`template_id`,`version_no`),
  KEY `idx_doc_version_state` (`template_id`,`state`),
  KEY `idx_doc_version_hash` (`content_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `template_key` varchar(100) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `doc_type` varchar(40) NOT NULL DEFAULT 'document',
  `title` varchar(200) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_doc_template_key_scope` (`template_key`,`client_id`),
  KEY `idx_doc_templates_type` (`doc_type`,`archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_files` (
  `document_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`document_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `document_files_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE,
  CONSTRAINT `document_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_templates` (
  `document_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `document_template_name` varchar(200) NOT NULL,
  `document_template_description` text DEFAULT NULL,
  `document_template_content` longtext NOT NULL,
  `document_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `document_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `document_template_archived_at` datetime DEFAULT NULL,
  `document_template_created_by` int(11) NOT NULL DEFAULT 0,
  `document_template_updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`document_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `document_versions` (
  `document_version_id` int(11) NOT NULL AUTO_INCREMENT,
  `document_version_name` varchar(200) NOT NULL,
  `document_version_description` text DEFAULT NULL,
  `document_version_content` longtext NOT NULL,
  `document_version_created_by` int(11) DEFAULT 0,
  `document_version_created_at` datetime NOT NULL,
  `document_version_document_id` int(11) NOT NULL,
  PRIMARY KEY (`document_version_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `documents` (
  `document_id` int(11) NOT NULL AUTO_INCREMENT,
  `document_name` varchar(200) NOT NULL,
  `document_description` text DEFAULT NULL,
  `document_content` longtext NOT NULL,
  `document_content_raw` longtext NOT NULL,
  `document_client_visible` int(11) NOT NULL DEFAULT 1,
  `document_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `document_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `document_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `document_archived_at` datetime DEFAULT NULL,
  `document_accessed_at` datetime DEFAULT NULL,
  `document_review_at` date DEFAULT NULL,
  `document_review_reminded_at` date DEFAULT NULL,
  `document_folder_id` int(11) NOT NULL DEFAULT 0,
  `document_created_by` int(11) NOT NULL DEFAULT 0,
  `document_updated_by` int(11) NOT NULL DEFAULT 0,
  `document_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`document_id`),
  KEY `idx_documents_review` (`document_review_at`),
  FULLTEXT KEY `document_content_raw` (`document_content_raw`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `domain_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `domain_history` (
  `domain_history_id` int(11) NOT NULL AUTO_INCREMENT,
  `domain_history_column` varchar(200) NOT NULL,
  `domain_history_old_value` text NOT NULL,
  `domain_history_new_value` text NOT NULL,
  `domain_history_domain_id` int(11) NOT NULL,
  `domain_history_modified_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`domain_history_id`),
  KEY `domain_history_domain_id` (`domain_history_domain_id`),
  CONSTRAINT `domain_history_ibfk_1` FOREIGN KEY (`domain_history_domain_id`) REFERENCES `domains` (`domain_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `domains`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `domains` (
  `domain_id` int(11) NOT NULL AUTO_INCREMENT,
  `domain_name` varchar(200) NOT NULL,
  `domain_description` text DEFAULT NULL,
  `domain_expire` date DEFAULT NULL,
  `domain_ip` varchar(255) DEFAULT NULL,
  `domain_name_servers` varchar(255) DEFAULT NULL,
  `domain_mail_servers` varchar(255) DEFAULT NULL,
  `domain_txt` text DEFAULT NULL,
  `domain_raw_whois` text DEFAULT NULL,
  `domain_notes` text DEFAULT NULL,
  `domain_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `domain_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `domain_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `domain_archived_at` datetime DEFAULT NULL,
  `domain_accessed_at` datetime DEFAULT NULL,
  `domain_registrar` int(11) NOT NULL DEFAULT 0,
  `domain_webhost` int(11) NOT NULL DEFAULT 0,
  `domain_dnshost` int(11) NOT NULL DEFAULT 0,
  `domain_mailhost` int(11) NOT NULL DEFAULT 0,
  `domain_client_id` int(11) NOT NULL DEFAULT 0,
  `domain_route_mail` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`domain_id`),
  KEY `idx_domains_client_archived_expire` (`domain_client_id`,`domain_archived_at`,`domain_expire`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `email_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_queue` (
  `email_id` int(11) NOT NULL AUTO_INCREMENT,
  `email_status` tinyint(1) NOT NULL DEFAULT 0,
  `email_recipient` varchar(255) NOT NULL,
  `email_recipient_name` varchar(255) DEFAULT NULL,
  `email_from` varchar(255) NOT NULL,
  `email_from_name` varchar(255) NOT NULL,
  `email_subject` varchar(255) NOT NULL,
  `email_content` longtext NOT NULL,
  `email_cal_str` varchar(1024) DEFAULT NULL,
  `email_queued_at` datetime NOT NULL DEFAULT current_timestamp(),
  `email_failed_at` datetime DEFAULT NULL,
  `email_attempts` tinyint(1) NOT NULL DEFAULT 0,
  `email_sent_at` datetime DEFAULT NULL,
  `email_message_id` varchar(255) DEFAULT NULL,
  `email_ticket_id` int(11) DEFAULT NULL,
  `email_auto` tinyint(1) NOT NULL DEFAULT 1,
  `email_started_at` datetime DEFAULT NULL,
  `email_alerted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`email_id`),
  KEY `idx_email_message_id` (`email_message_id`),
  KEY `idx_email_status` (`email_status`,`email_queued_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_binaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_binaries` (
  `binary_id` int(11) NOT NULL AUTO_INCREMENT,
  `version` varchar(40) NOT NULL,
  `arch` varchar(10) NOT NULL,
  `sha256` char(64) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `storage_name` varchar(64) NOT NULL,
  `uploaded_by` int(11) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `os` varchar(10) NOT NULL DEFAULT 'windows',
  PRIMARY KEY (`binary_id`),
  UNIQUE KEY `uniq_version_arch_os` (`version`,`arch`,`os`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_change_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_change_records` (
  `change_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `occurred_at` datetime NOT NULL,
  `received_at` datetime NOT NULL,
  `kind` varchar(12) NOT NULL,
  `watch` varchar(48) NOT NULL,
  `change_type` tinyint(4) NOT NULL,
  `target` varchar(300) NOT NULL DEFAULT '',
  `item` varchar(200) NOT NULL DEFAULT '',
  `old_value` varchar(512) NOT NULL DEFAULT '',
  `new_value` varchar(512) NOT NULL DEFAULT '',
  `summary` varchar(200) NOT NULL DEFAULT '',
  `old_hash` char(32) NOT NULL DEFAULT '',
  `new_hash` char(32) NOT NULL DEFAULT '',
  `actor` varchar(120) NOT NULL DEFAULT '',
  `process` varchar(200) NOT NULL DEFAULT '',
  `flags` tinyint(4) NOT NULL DEFAULT 0,
  `dedupe` binary(16) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`change_id`),
  UNIQUE KEY `uq_device_dedupe` (`device_id`,`dedupe`),
  KEY `idx_device_time` (`device_id`,`occurred_at`),
  KEY `idx_occurred` (`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_change_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_change_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `watch` varchar(48) NOT NULL DEFAULT '',
  `kind` varchar(12) NOT NULL DEFAULT '',
  `target_contains` varchar(200) NOT NULL DEFAULT '',
  `item_contains` varchar(200) NOT NULL DEFAULT '',
  `change_type` tinyint(4) NOT NULL DEFAULT 0,
  `threshold` int(11) NOT NULL DEFAULT 1,
  `window_min` int(11) NOT NULL DEFAULT 5,
  `severity` varchar(4) NOT NULL DEFAULT 'warn',
  `resolve_after_min` int(11) NOT NULL DEFAULT 60,
  `recommended` varchar(40) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`rule_id`),
  KEY `idx_enabled_client` (`enabled`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_change_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_change_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `config_json` text DEFAULT NULL,
  `limits_json` text DEFAULT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_change_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_change_state` (
  `device_id` int(11) NOT NULL,
  `row_count` int(11) NOT NULL DEFAULT 0,
  `dropped_total` bigint(20) NOT NULL DEFAULT 0,
  `last_change_at` datetime DEFAULT NULL,
  `last_batch_at` datetime DEFAULT NULL,
  `window_start` datetime DEFAULT NULL,
  `window_count` int(11) NOT NULL DEFAULT 0,
  `config_version` char(16) NOT NULL DEFAULT '',
  `monitor_json` text DEFAULT NULL,
  `monitor_at` datetime DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_check_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_check_history` (
  `hist_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `check_key` varchar(100) NOT NULL,
  `status` varchar(10) NOT NULL,
  `detail` varchar(200) NOT NULL DEFAULT '',
  `reported_at` datetime NOT NULL,
  PRIMARY KEY (`hist_id`),
  KEY `idx_check_time` (`device_id`,`check_key`,`reported_at`),
  KEY `idx_time` (`reported_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_checkins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_checkins` (
  `device_id` int(11) NOT NULL,
  `seq` bigint(20) NOT NULL,
  `received_at` datetime NOT NULL DEFAULT current_timestamp(),
  `collected_at` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`,`seq`),
  KEY `idx_received` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_checks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_checks` (
  `device_id` int(11) NOT NULL,
  `check_key` varchar(100) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'unknown',
  `detail` varchar(500) NOT NULL DEFAULT '',
  `consecutive_failures` int(11) NOT NULL DEFAULT 0,
  `consecutive_ok` int(11) NOT NULL DEFAULT 0,
  `episode` int(11) NOT NULL DEFAULT 0,
  `alert_id` int(11) DEFAULT NULL,
  `last_reported_at` datetime DEFAULT NULL,
  `last_changed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`,`check_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_config_seq`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_config_seq` (
  `name` varchar(40) NOT NULL,
  `seq` bigint(20) unsigned NOT NULL,
  `body_hash` char(64) NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_devices` (
  `device_id` int(11) NOT NULL AUTO_INCREMENT,
  `install_id` char(36) NOT NULL,
  `machine_guid` varchar(64) DEFAULT NULL,
  `hostname` varchar(200) NOT NULL DEFAULT '',
  `os` varchar(20) NOT NULL DEFAULT 'windows',
  `os_version` varchar(200) NOT NULL DEFAULT '',
  `arch` varchar(10) NOT NULL DEFAULT '',
  `detected_type` varchar(20) DEFAULT NULL,
  `serial` varchar(100) DEFAULT NULL,
  `manufacturer` varchar(200) DEFAULT NULL,
  `model` varchar(200) DEFAULT NULL,
  `mac_addresses` text DEFAULT NULL,
  `agent_version` varchar(40) NOT NULL DEFAULT '',
  `asset_id` int(11) DEFAULT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `location_id` int(11) NOT NULL DEFAULT 0,
  `ring` varchar(20) NOT NULL DEFAULT 'stable',
  `link_state` varchar(20) NOT NULL DEFAULT 'pending_approval',
  `match_reason` varchar(60) NOT NULL DEFAULT '',
  `match_candidates_json` text DEFAULT NULL,
  `token_hash` char(64) NOT NULL DEFAULT '',
  `token_issued_at` datetime DEFAULT NULL,
  `token_expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_reason` varchar(100) DEFAULT NULL,
  `retired_at` datetime DEFAULT NULL,
  `device_automation_disabled` tinyint(1) NOT NULL DEFAULT 0,
  `enrolled_via_token_id` int(11) DEFAULT NULL,
  `enroll_count` int(11) NOT NULL DEFAULT 1,
  `first_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_checkin_at` datetime DEFAULT NULL,
  `last_collected_at` datetime DEFAULT NULL,
  `last_inventory_at` datetime DEFAULT NULL,
  `last_ip` varchar(64) DEFAULT NULL,
  `last_seq` bigint(20) NOT NULL DEFAULT 0,
  `inventory_json` mediumtext DEFAULT NULL,
  `last_metrics_json` text DEFAULT NULL,
  `logged_in_user` varchar(200) DEFAULT NULL,
  `pending_reboot` tinyint(1) DEFAULT NULL,
  `uptime_s` bigint(20) DEFAULT NULL,
  `update_state_json` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `clock_skew_s` int(11) DEFAULT NULL,
  `clock_skew_at` datetime DEFAULT NULL,
  `clock_offset_s` int(11) DEFAULT NULL,
  `clock_skew_event_at` datetime DEFAULT NULL,
  `last_reject_reason` varchar(200) DEFAULT NULL,
  `last_reject_at` datetime DEFAULT NULL,
  `kind` varchar(10) NOT NULL DEFAULT 'agent',
  `contact_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`device_id`),
  UNIQUE KEY `uniq_install` (`install_id`),
  KEY `idx_token_hash` (`token_hash`),
  KEY `idx_asset` (`asset_id`),
  KEY `idx_machine_guid` (`machine_guid`),
  KEY `idx_serial` (`serial`),
  KEY `idx_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_enroll_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_enroll_attempts` (
  `attempt_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) NOT NULL,
  `ip_text` varchar(64) NOT NULL DEFAULT '',
  `success` tinyint(1) NOT NULL DEFAULT 0,
  `reason` varchar(40) NOT NULL DEFAULT '',
  `token_selector` varchar(12) NOT NULL DEFAULT '',
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`attempt_id`),
  KEY `idx_ip_time` (`ip_hash`,`attempted_at`),
  KEY `idx_time` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_enrollment_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_enrollment_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `token_selector` char(12) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  `client_id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL DEFAULT 0,
  `ring` varchar(20) NOT NULL DEFAULT 'stable',
  `expires_at` datetime NOT NULL,
  `max_uses` int(11) NOT NULL DEFAULT 1,
  `use_count` int(11) NOT NULL DEFAULT 0,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by` int(11) DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `kind` varchar(10) NOT NULL DEFAULT 'agent',
  `contact_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `uniq_selector` (`token_selector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `panel_client_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `panel_client_settings` (
  `client_id` int(11) NOT NULL,
  `allow_client_level_tickets` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `panel_ticket_owner`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `panel_ticket_owner` (
  `owner_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) DEFAULT NULL,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `request_id` char(36) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`owner_id`),
  UNIQUE KEY `uniq_ticket` (`ticket_id`),
  UNIQUE KEY `uniq_device_request` (`device_id`,`request_id`),
  KEY `idx_device_created` (`device_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_build_chunks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_build_chunks` (
  `job_id` int(11) NOT NULL,
  `file_name` varchar(64) NOT NULL,
  `chunk_index` int(11) NOT NULL,
  `chunk_total` int(11) NOT NULL,
  `chunk_sha256` char(64) NOT NULL,
  `size_bytes` int(11) NOT NULL,
  `storage_name` char(32) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job_id`,`file_name`,`chunk_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_build_hosts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_build_hosts` (
  `host_id` int(11) NOT NULL AUTO_INCREMENT,
  `host_name` varchar(80) NOT NULL,
  `token_selector` char(16) NOT NULL,
  `token_salt` char(32) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) NOT NULL DEFAULT 0,
  `rotated_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `last_version` varchar(40) DEFAULT NULL,
  `last_caps` varchar(80) DEFAULT NULL,
  PRIMARY KEY (`host_id`),
  UNIQUE KEY `uniq_selector` (`token_selector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_build_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_build_jobs` (
  `job_id` int(11) NOT NULL AUTO_INCREMENT,
  `version` varchar(30) NOT NULL,
  `source_ref` varchar(64) NOT NULL DEFAULT 'main',
  `want_msi` tinyint(1) NOT NULL DEFAULT 1,
  `state` varchar(16) NOT NULL DEFAULT 'queued',
  `host_id` int(11) DEFAULT NULL,
  `lease_expires_at` datetime DEFAULT NULL,
  `auto_publish` tinyint(1) NOT NULL DEFAULT 0,
  `ring` varchar(8) NOT NULL DEFAULT '',
  `rollout_pct` tinyint(3) unsigned NOT NULL DEFAULT 10,
  `activate` tinyint(1) NOT NULL DEFAULT 0,
  `requested_by` int(11) NOT NULL DEFAULT 0,
  `requested_by_name` varchar(80) NOT NULL DEFAULT '',
  `note` varchar(500) NOT NULL DEFAULT '',
  `log_tail` varchar(4200) NOT NULL DEFAULT '',
  `manifest` mediumtext DEFAULT NULL,
  `result` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  `progress_stage` varchar(24) NOT NULL DEFAULT '',
  `progress_pct` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `progress_detail` varchar(120) NOT NULL DEFAULT '',
  `progress_at` datetime DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  KEY `idx_state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_feed_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_feed_state` (
  `state_key` varchar(64) NOT NULL,
  `state_value` mediumtext DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`state_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_installer_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_installer_options` (
  `token_id` int(11) NOT NULL,
  `install_mesh_agent` tinyint(1) NOT NULL DEFAULT 0,
  `device_type` varchar(20) NOT NULL DEFAULT 'auto',
  `managed_externally` tinyint(1) NOT NULL DEFAULT 0,   -- RivetCore migration 0049 (rc.60)
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_jobs` (
  `job_id` char(36) NOT NULL,
  `device_id` int(11) NOT NULL,
  `asset_id` int(11) DEFAULT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `type` varchar(20) NOT NULL,
  `script` mediumtext DEFAULT NULL,
  `params_json` text DEFAULT NULL,
  `timeout_s` int(11) NOT NULL DEFAULT 300,
  `max_output_bytes` int(11) NOT NULL DEFAULT 65536,
  `destructive` tinyint(1) NOT NULL DEFAULT 0,
  `run_as` varchar(40) NOT NULL DEFAULT 'SYSTEM',
  `state` varchar(12) NOT NULL DEFAULT 'queued',
  `reason` varchar(60) DEFAULT NULL,
  `attempt` int(11) NOT NULL DEFAULT 1,
  `offered_count` int(11) NOT NULL DEFAULT 0,
  `last_offered_at` datetime DEFAULT NULL,
  `issued_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `exit_code` int(11) DEFAULT NULL,
  `output` mediumtext DEFAULT NULL,
  `output_truncated` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `execution_context_requested` varchar(16) NOT NULL DEFAULT 'system',
  `execution_context_actual` varchar(16) DEFAULT NULL,
  `context_reason` varchar(40) DEFAULT NULL,
  `user_session` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  KEY `idx_device_state` (`device_id`,`state`),
  KEY `idx_state_updated` (`state`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_linux_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_linux_files` (
  `file_id` int(11) NOT NULL AUTO_INCREMENT,
  `version` varchar(40) NOT NULL,
  `name` varchar(60) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `arch` varchar(10) NOT NULL DEFAULT '',
  `storage_name` char(32) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `sha256` char(64) NOT NULL,
  `source` varchar(12) NOT NULL DEFAULT 'upload',
  `uploaded_by` int(11) NOT NULL DEFAULT 0,
  `release_ring` varchar(10) DEFAULT NULL,
  `rollout_pct` tinyint(4) NOT NULL DEFAULT 100,
  `notes` varchar(300) NOT NULL DEFAULT '',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`file_id`),
  UNIQUE KEY `uniq_version_name` (`version`,`name`),
  UNIQUE KEY `uniq_storage` (`storage_name`),
  KEY `idx_current` (`name`,`is_current`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_log_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_log_events` (
  `event_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `occurred_at` datetime NOT NULL,
  `received_at` datetime NOT NULL,
  `level` tinyint(4) NOT NULL,
  `source` varchar(100) NOT NULL DEFAULT '',
  `code` int(11) DEFAULT NULL,
  `message` varchar(1024) NOT NULL DEFAULT '',
  `dedupe` binary(16) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`event_id`),
  UNIQUE KEY `uq_device_dedupe` (`device_id`,`dedupe`),
  KEY `idx_device_time` (`device_id`,`occurred_at`),
  KEY `idx_occurred` (`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_log_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_log_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `min_level` tinyint(4) NOT NULL DEFAULT 2,
  `source_contains` varchar(100) NOT NULL DEFAULT '',
  `code` int(11) DEFAULT NULL,
  `contains` varchar(200) NOT NULL DEFAULT '',
  `threshold` int(11) NOT NULL DEFAULT 1,
  `window_min` int(11) NOT NULL DEFAULT 5,
  `severity` varchar(4) NOT NULL DEFAULT 'warn',
  `resolve_after_min` int(11) NOT NULL DEFAULT 30,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`rule_id`),
  KEY `idx_enabled_client` (`enabled`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_log_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_log_state` (
  `device_id` int(11) NOT NULL,
  `row_count` int(11) NOT NULL DEFAULT 0,
  `dropped_total` bigint(20) NOT NULL DEFAULT 0,
  `last_event_at` datetime DEFAULT NULL,
  `last_batch_at` datetime DEFAULT NULL,
  `window_start` datetime DEFAULT NULL,
  `window_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_mesh_agents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_mesh_agents` (
  `device_id` int(11) NOT NULL,
  `installed` tinyint(1) NOT NULL DEFAULT 0,
  `version` varchar(60) NOT NULL DEFAULT '',
  `node_id` varchar(200) NOT NULL DEFAULT '',
  `error` varchar(300) NOT NULL DEFAULT '',
  `map_state` varchar(20) NOT NULL DEFAULT '',
  `conflict_device_id` int(11) DEFAULT NULL,
  `first_installed_at` datetime DEFAULT NULL,
  `reported_at` datetime NOT NULL,
  `changed_at` datetime NOT NULL,
  `verify_json` text DEFAULT NULL,   -- RivetCore migration 0052 (rc.67)
  PRIMARY KEY (`device_id`),
  KEY `idx_node` (`node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_mesh_nodes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_mesh_nodes` (
  `device_id` int(11) NOT NULL,
  `mesh_node_id` varchar(200) NOT NULL,
  `source` varchar(10) NOT NULL DEFAULT 'manual',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`device_id`),
  KEY `idx_node` (`mesh_node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_mesh_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_mesh_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `group_id` varchar(128) NOT NULL DEFAULT '',
  `group_id_url` varchar(64) NOT NULL DEFAULT '',
  `server_cert_pin` varchar(96) NOT NULL DEFAULT '',
  `auto_map_overwrite` tinyint(1) NOT NULL DEFAULT 0,
  `mesh_hide` tinyint(3) unsigned NOT NULL DEFAULT 31,
  `mesh_hide_tools` tinyint(3) unsigned DEFAULT NULL,
  `agent_ids_json` text DEFAULT NULL,
  `install_args_json` text DEFAULT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  `verify_json` text DEFAULT NULL,   -- RivetCore migration 0052 (rc.67)
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_msi_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_msi_templates` (
  `template_id` int(11) NOT NULL AUTO_INCREMENT,
  `version` varchar(40) NOT NULL,
  `arch` varchar(10) NOT NULL,
  `sha256` char(64) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `storage_name` varchar(64) NOT NULL,
  `arch_source` varchar(10) NOT NULL DEFAULT 'declared',
  `uploaded_by` int(11) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`template_id`),
  UNIQUE KEY `uniq_version_arch` (`version`,`arch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_releases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_releases` (
  `release_id` int(11) NOT NULL AUTO_INCREMENT,
  `version` varchar(40) NOT NULL,
  `url` varchar(500) NOT NULL,
  `sha256` char(64) NOT NULL,
  `min_version` varchar(40) NOT NULL DEFAULT '0.0.0',
  `ring` varchar(20) NOT NULL DEFAULT 'stable',
  `rollout_pct` int(11) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `notes` varchar(500) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `arch` varchar(10) NOT NULL DEFAULT '',
  `binary_id` int(11) DEFAULT NULL,
  `os` varchar(10) NOT NULL DEFAULT 'windows',
  PRIMARY KEY (`release_id`),
  UNIQUE KEY `uniq_version_ring_arch_os` (`version`,`ring`,`arch`,`os`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_remote_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_remote_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `transfer_allow_json` text DEFAULT NULL,
  `logs_collect_json` text DEFAULT NULL,
  `limits_json` text DEFAULT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `service_url` varchar(500) NOT NULL DEFAULT '',
  `integration_id` int(11) NOT NULL DEFAULT 0,
  `check_in_interval_s` int(11) NOT NULL DEFAULT 300,
  `collect_interval_s` int(11) NOT NULL DEFAULT 60,
  `offline_after_s` int(11) NOT NULL DEFAULT 900,
  `stale_after_s` int(11) NOT NULL DEFAULT 604800,
  `failure_debounce` int(11) NOT NULL DEFAULT 3,
  `recovery_debounce` int(11) NOT NULL DEFAULT 2,
  `retention_days` int(11) NOT NULL DEFAULT 30,
  `job_retention_days` int(11) NOT NULL DEFAULT 180,
  `job_output_max_bytes` int(11) NOT NULL DEFAULT 65536,
  `job_default_timeout_s` int(11) NOT NULL DEFAULT 300,
  `job_max_timeout_s` int(11) NOT NULL DEFAULT 3600,
  `job_expiry_s` int(11) NOT NULL DEFAULT 3600,
  `job_ack_timeout_s` int(11) NOT NULL DEFAULT 120,
  `job_max_attempts` int(11) NOT NULL DEFAULT 3,
  `enroll_max_ttl_h` int(11) NOT NULL DEFAULT 72,
  `unmatched_policy` varchar(20) NOT NULL DEFAULT 'approval',
  `checks_json` text DEFAULT NULL,
  `signing_key_id` varchar(32) NOT NULL DEFAULT '',
  `signing_public_key` varchar(100) NOT NULL DEFAULT '',
  `signing_private_key_enc` text DEFAULT NULL,
  `signing_key_created_at` datetime DEFAULT NULL,
  `mesh_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `mesh_url` varchar(500) NOT NULL DEFAULT '',
  `mesh_domain` varchar(100) NOT NULL DEFAULT '',
  `mesh_login_key_enc` text DEFAULT NULL,
  `mesh_account_template` varchar(100) NOT NULL DEFAULT 'rivetit-support',
  `mesh_policy` varchar(20) NOT NULL DEFAULT 'unattended',
  `mesh_token_ttl_s` int(11) NOT NULL DEFAULT 300,
  `coexistence_policy` text DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `ca_pem` text DEFAULT NULL,
  `features_json` text DEFAULT NULL,
  `limits_json` text DEFAULT NULL,
  `shed_level` tinyint(1) NOT NULL DEFAULT 0,
  `ingest_mode` varchar(10) NOT NULL DEFAULT 'sync',
  `max_devices` int(11) NOT NULL DEFAULT 0,
  `data_store` varchar(16) NOT NULL DEFAULT 'mariadb',
  `data_store_phase` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `endpoint_agent_transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `endpoint_agent_transfers` (
  `transfer_id` char(36) NOT NULL,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `asset_id` int(11) DEFAULT NULL,
  `direction` varchar(8) NOT NULL,
  `remote_path` varchar(1024) NOT NULL,
  `file_name` varchar(120) NOT NULL DEFAULT '',
  `state` varchar(20) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `received_bytes` bigint(20) NOT NULL DEFAULT 0,
  `served_bytes` bigint(20) NOT NULL DEFAULT 0,
  `max_bytes` bigint(20) NOT NULL DEFAULT 0,
  `sha256` char(64) DEFAULT NULL,
  `token_hash` char(64) NOT NULL,
  `storage_name` varchar(60) NOT NULL,
  `overwrite` tinyint(1) NOT NULL DEFAULT 0,
  `job_id` char(36) DEFAULT NULL,
  `error` varchar(200) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`transfer_id`),
  KEY `idx_device_created` (`device_id`,`created_at`),
  KEY `idx_state_expires` (`state`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `entity_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `entity_links` (
  `link_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `src_type` varchar(30) NOT NULL,
  `src_id` int(11) NOT NULL,
  `dst_type` varchar(30) NOT NULL,
  `dst_id` int(11) NOT NULL,
  `link_type` enum('depends_on','runs_on','supported_by','documented_by','related') NOT NULL DEFAULT 'related',
  `note` varchar(500) DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`link_id`),
  UNIQUE KEY `uniq_entity_link` (`src_type`,`src_id`,`dst_type`,`dst_id`,`link_type`),
  KEY `idx_entity_links_dst` (`dst_type`,`dst_id`),
  KEY `idx_entity_links_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expenses` (
  `expense_id` int(11) NOT NULL AUTO_INCREMENT,
  `expense_description` text DEFAULT NULL,
  `expense_amount` decimal(15,2) NOT NULL,
  `expense_currency_code` varchar(200) NOT NULL,
  `expense_date` date NOT NULL,
  `expense_reference` varchar(200) DEFAULT NULL,
  `expense_payment_method` varchar(200) DEFAULT NULL,
  `expense_receipt` varchar(200) DEFAULT NULL,
  `expense_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expense_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `expense_archived_at` datetime DEFAULT NULL,
  `expense_vendor_id` int(11) NOT NULL DEFAULT 0,
  `expense_client_id` int(11) NOT NULL DEFAULT 0,
  `expense_category_id` int(11) NOT NULL DEFAULT 0,
  `expense_account_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`expense_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `files` (
  `file_id` int(11) NOT NULL AUTO_INCREMENT,
  `file_reference_name` varchar(200) DEFAULT NULL,
  `file_name` varchar(200) NOT NULL,
  `file_description` varchar(250) DEFAULT NULL,
  `file_ext` varchar(10) DEFAULT NULL,
  `file_size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `file_mime_type` varchar(100) DEFAULT NULL,
  `file_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `file_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `file_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `file_archived_at` datetime DEFAULT NULL,
  `file_accessed_at` datetime DEFAULT NULL,
  `file_created_by` int(11) NOT NULL DEFAULT 0,
  `file_folder_id` int(11) NOT NULL DEFAULT 0,
  `file_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `folders` (
  `folder_id` int(11) NOT NULL AUTO_INCREMENT,
  `folder_name` varchar(200) NOT NULL,
  `parent_folder` int(11) NOT NULL DEFAULT 0,
  `folder_location` int(11) DEFAULT 0,
  `folder_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`folder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `history` (
  `history_id` int(11) NOT NULL AUTO_INCREMENT,
  `history_status` varchar(200) NOT NULL,
  `history_description` varchar(200) NOT NULL,
  `history_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `history_invoice_id` int(11) NOT NULL DEFAULT 0,
  `history_recurring_invoice_id` int(11) NOT NULL DEFAULT 0,
  `history_quote_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`history_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `holidays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `holidays` (
  `holiday_id` int(11) NOT NULL AUTO_INCREMENT,
  `holiday_country` varchar(200) NOT NULL,
  `holiday_year` int(4) NOT NULL,
  `holiday_date` date NOT NULL,
  `holiday_name` varchar(150) NOT NULL,
  `holiday_is_custom` tinyint(1) NOT NULL DEFAULT 0,
  `holiday_created_by` int(11) NOT NULL DEFAULT 0,
  `holiday_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`holiday_id`),
  KEY `idx_holidays_country_year` (`holiday_country`,`holiday_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `integration_client_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `integration_client_map` (
  `map_id` int(11) NOT NULL AUTO_INCREMENT,
  `integration_id` int(11) NOT NULL,
  `external_name` varchar(200) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `map_status` enum('mapped','pending','ignored') NOT NULL DEFAULT 'pending',
  `sample_host` varchar(200) DEFAULT NULL,
  `seen_count` int(11) NOT NULL DEFAULT 1,
  `first_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`map_id`),
  UNIQUE KEY `uniq_integration_external` (`integration_id`,`external_name`),
  KEY `idx_integration_client_map_status` (`map_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `integration_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `integration_jobs` (
  `job_id` int(11) NOT NULL AUTO_INCREMENT,
  `integration_id` int(11) DEFAULT NULL,
  `job_type` varchar(100) NOT NULL,
  `resource_type` varchar(100) DEFAULT NULL,
  `status` enum('pending','running','completed','failed','dead_letter') NOT NULL DEFAULT 'pending',
  `priority` int(11) NOT NULL DEFAULT 0,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 5,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `started_at` datetime DEFAULT NULL,
  `heartbeat_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `payload` text DEFAULT NULL,
  `result` text DEFAULT NULL,
  `error` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job_id`),
  KEY `idx_integration_jobs_status_available` (`status`,`available_at`),
  KEY `idx_integration_jobs_status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoice_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(200) NOT NULL,
  `item_description` text DEFAULT NULL,
  `item_quantity` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_tax` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_order` int(11) NOT NULL DEFAULT 0,
  `item_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `item_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `item_archived_at` datetime DEFAULT NULL,
  `item_tax_id` int(11) NOT NULL DEFAULT 0,
  `item_product_id` int(11) NOT NULL DEFAULT 0,
  `item_invoice_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoice_charge_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_charge_attempts` (
  `attempt_id` int(11) NOT NULL AUTO_INCREMENT,
  `attempt_invoice_id` int(11) NOT NULL,
  `attempt_key` varchar(120) NOT NULL,
  `attempt_balance_cents` bigint(20) NOT NULL DEFAULT 0,
  `attempt_method_id` int(11) NOT NULL DEFAULT 0,
  `attempt_source` varchar(20) NOT NULL DEFAULT '',
  `attempt_status` varchar(20) NOT NULL DEFAULT 'processing',
  `attempt_pi_id` varchar(100) NOT NULL DEFAULT '',
  `attempt_error` varchar(255) NOT NULL DEFAULT '',
  `attempt_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `attempt_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`attempt_id`),
  UNIQUE KEY `uniq_charge_attempt_key` (`attempt_key`),
  KEY `idx_charge_attempt_invoice` (`attempt_invoice_id`,`attempt_status`),
  KEY `idx_charge_attempt_pi` (`attempt_pi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_reversals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_reversals` (
  `reversal_id` int(11) NOT NULL AUTO_INCREMENT,
  `reversal_ref` varchar(100) NOT NULL,
  `reversal_kind` varchar(10) NOT NULL DEFAULT 'refund',
  `reversal_payment_id` int(11) NOT NULL DEFAULT 0,
  `reversal_invoice_id` int(11) NOT NULL DEFAULT 0,
  `reversal_pi_id` varchar(100) NOT NULL DEFAULT '',
  `reversal_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `reversal_currency` varchar(10) NOT NULL DEFAULT '',
  `reversal_status` varchar(40) NOT NULL DEFAULT '',
  `reversal_event_type` varchar(60) NOT NULL DEFAULT '',
  `reversal_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reversal_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`reversal_id`),
  UNIQUE KEY `uniq_payment_reversal_ref` (`reversal_ref`),
  KEY `idx_payment_reversal_payment` (`reversal_payment_id`),
  KEY `idx_payment_reversal_invoice` (`reversal_invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `invoice_id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_prefix` varchar(200) DEFAULT NULL,
  `invoice_number` int(11) NOT NULL,
  `invoice_scope` varchar(255) DEFAULT NULL,
  `invoice_status` varchar(200) NOT NULL,
  `invoice_date` date NOT NULL,
  `invoice_due` date NOT NULL,
  `invoice_discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `invoice_credit_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `invoice_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `invoice_currency_code` varchar(200) NOT NULL,
  `invoice_note` text DEFAULT NULL,
  `invoice_url_key` varchar(200) DEFAULT NULL,
  `invoice_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `invoice_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `invoice_archived_at` datetime DEFAULT NULL,
  `invoice_category_id` int(11) NOT NULL,
  `invoice_recurring_invoice_id` int(11) NOT NULL DEFAULT 0,
  `invoice_client_id` int(11) NOT NULL,
  PRIMARY KEY (`invoice_id`),
  UNIQUE KEY `uniq_invoices_prefix_number` (`invoice_prefix`,`invoice_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kb_article_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kb_article_attachments` (
  `kb_article_attachment_id` int(11) NOT NULL AUTO_INCREMENT,
  `kb_article_attachment_name` varchar(255) NOT NULL,
  `kb_article_attachment_reference_name` varchar(255) NOT NULL,
  `kb_article_attachment_kb_article_id` int(11) NOT NULL,
  `kb_article_attachment_created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`kb_article_attachment_id`),
  KEY `kb_article_attachment_kb_article_id` (`kb_article_attachment_kb_article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kb_article_embeds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kb_article_embeds` (
  `kb_article_embed_id` int(11) NOT NULL AUTO_INCREMENT,
  `kb_article_embed_kb_article_id` int(11) NOT NULL,
  `kb_article_embed_name` varchar(255) NOT NULL,
  `kb_article_embed_untrusted_html` longtext DEFAULT NULL,
  `kb_article_embed_text` mediumtext DEFAULT NULL,
  `kb_article_embed_sha256` char(64) NOT NULL DEFAULT '',
  `kb_article_embed_height` int(11) NOT NULL DEFAULT 480,
  `kb_article_embed_created_by` int(11) NOT NULL DEFAULT 0,
  `kb_article_embed_created_at` datetime DEFAULT current_timestamp(),
  `kb_article_embed_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`kb_article_embed_id`),
  KEY `kb_article_embed_kb_article_id` (`kb_article_embed_kb_article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kb_articles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kb_articles` (
  `kb_article_id` int(11) NOT NULL AUTO_INCREMENT,
  `kb_article_title` varchar(255) NOT NULL,
  `kb_article_content` mediumtext DEFAULT NULL,
  `kb_article_content_raw` mediumtext DEFAULT NULL,
  `kb_article_client_id` int(11) NOT NULL DEFAULT 0,
  `kb_article_client_visible` tinyint(1) NOT NULL DEFAULT 1,
  `kb_article_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `kb_article_created_by` int(11) NOT NULL DEFAULT 0,
  `kb_article_updated_by` int(11) NOT NULL DEFAULT 0,
  `kb_article_created_at` datetime DEFAULT current_timestamp(),
  `kb_article_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `kb_article_archived_at` datetime DEFAULT NULL,
  `kb_article_category_id` int(11) NOT NULL DEFAULT 0,
  `kb_article_review_due_at` date DEFAULT NULL,
  `kb_article_reviewer_user_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`kb_article_id`),
  KEY `kb_article_client_id` (`kb_article_client_id`),
  KEY `kb_article_category_id` (`kb_article_category_id`),
  FULLTEXT KEY `kb_article_content_raw` (`kb_article_content_raw`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kb_article_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kb_article_versions` (
  `kb_article_version_id` int(11) NOT NULL AUTO_INCREMENT,
  `kb_article_version_kb_article_id` int(11) NOT NULL,
  `kb_article_version_content` mediumtext DEFAULT NULL,
  `kb_article_version_content_raw` mediumtext DEFAULT NULL,
  `kb_article_version_edited_by` int(11) DEFAULT NULL,
  `kb_article_version_edited_at` datetime DEFAULT current_timestamp(),
  `kb_article_version_number` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`kb_article_version_id`),
  KEY `kb_article_version_kb_article_id` (`kb_article_version_kb_article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kb_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kb_categories` (
  `kb_category_id` int(11) NOT NULL AUTO_INCREMENT,
  `kb_category_name` varchar(100) NOT NULL,
  `kb_category_parent_id` int(11) NOT NULL DEFAULT 0,
  `kb_category_client_id` int(11) NOT NULL DEFAULT 0,
  `kb_category_order` int(11) NOT NULL DEFAULT 0,
  `kb_category_created_at` datetime DEFAULT current_timestamp(),
  `kb_category_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`kb_category_id`),
  KEY `kb_category_client_id` (`kb_category_client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `labor_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `labor_types` (
  `labor_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `labor_type_name` varchar(100) NOT NULL,
  `labor_type_rate` decimal(15,2) NOT NULL DEFAULT 0.00,
  `labor_type_color` varchar(20) NOT NULL DEFAULT '#6c757d',
  `labor_type_order` int(11) NOT NULL DEFAULT 0,
  `labor_type_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`labor_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `location_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `location_tags` (
  `location_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  PRIMARY KEY (`location_id`,`tag_id`),
  KEY `tag_id` (`tag_id`),
  CONSTRAINT `location_tags_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `locations` (`location_id`) ON DELETE CASCADE,
  CONSTRAINT `location_tags_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations` (
  `location_id` int(11) NOT NULL AUTO_INCREMENT,
  `location_name` varchar(200) NOT NULL,
  `location_description` text DEFAULT NULL,
  `location_country` varchar(200) DEFAULT NULL,
  `location_address` varchar(200) DEFAULT NULL,
  `location_city` varchar(200) DEFAULT NULL,
  `location_state` varchar(200) DEFAULT NULL,
  `location_zip` varchar(200) DEFAULT NULL,
  `location_phone_country_code` varchar(10) DEFAULT NULL,
  `location_phone` varchar(200) DEFAULT NULL,
  `location_phone_extension` varchar(10) DEFAULT NULL,
  `location_fax_country_code` varchar(10) DEFAULT NULL,
  `location_fax` varchar(200) DEFAULT NULL,
  `location_hours` varchar(200) DEFAULT NULL,
  `location_wan_ip` varchar(255) DEFAULT NULL,
  `location_photo` varchar(200) DEFAULT NULL,
  `location_primary` tinyint(1) NOT NULL DEFAULT 0,
  `location_notes` text DEFAULT NULL,
  `location_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `location_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `location_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `location_archived_at` datetime DEFAULT NULL,
  `location_accessed_at` datetime DEFAULT NULL,
  `location_contact_id` int(11) NOT NULL DEFAULT 0,
  `location_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `logs` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `log_type` varchar(200) NOT NULL,
  `log_action` varchar(255) NOT NULL,
  `log_description` varchar(1000) NOT NULL,
  `log_ip` varchar(200) DEFAULT NULL,
  `log_user_agent` varchar(250) DEFAULT NULL,
  `log_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `log_client_id` int(11) NOT NULL DEFAULT 0,
  `log_user_id` int(11) NOT NULL DEFAULT 0,
  `log_entity_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`log_id`),
  KEY `idx_logs_client_created` (`log_client_id`,`log_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_alerts` (
  `alert_key` varchar(120) NOT NULL,
  `alert_last_sent_at` datetime NOT NULL,
  `alert_last_detail` varchar(500) DEFAULT NULL,
  `alert_count` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`alert_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_intake_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_intake_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` varchar(255) NOT NULL DEFAULT '',
  `setting_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_intake_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_intake_state` (
  `intake_id` int(11) NOT NULL AUTO_INCREMENT,
  `intake_mailbox_id` int(11) NOT NULL,
  `intake_key` char(40) NOT NULL,
  `intake_message_id` varchar(255) DEFAULT NULL,
  `intake_from_email` varchar(200) DEFAULT NULL,
  `intake_subject` varchar(500) DEFAULT NULL,
  `intake_attempts` int(11) NOT NULL DEFAULT 0,
  `intake_last_error` varchar(500) DEFAULT NULL,
  `intake_state` varchar(12) NOT NULL DEFAULT 'pending',
  `intake_first_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `intake_last_attempt_at` datetime DEFAULT NULL,
  `intake_quarantined_at` datetime DEFAULT NULL,
  PRIMARY KEY (`intake_id`),
  UNIQUE KEY `uq_intake_key` (`intake_mailbox_id`,`intake_key`),
  KEY `idx_intake_state` (`intake_state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_log` (
  `mail_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `mail_log_mailbox_id` int(11) DEFAULT NULL,
  `mail_log_from_email` varchar(200) DEFAULT NULL,
  `mail_log_from_name` varchar(200) DEFAULT NULL,
  `mail_log_subject` varchar(500) DEFAULT NULL,
  `mail_log_outcome` varchar(30) NOT NULL,
  `mail_log_detail` varchar(500) DEFAULT NULL,
  `mail_log_ticket_id` int(11) DEFAULT NULL,
  `mail_log_mail_request_id` int(11) DEFAULT NULL,
  `mail_log_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`mail_log_id`),
  KEY `idx_mail_log_created` (`mail_log_created_at`),
  KEY `idx_mail_log_mailbox` (`mail_log_mailbox_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_request_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_request_attachments` (
  `mail_request_attachment_id` int(11) NOT NULL AUTO_INCREMENT,
  `mail_request_attachment_name` varchar(255) NOT NULL,
  `mail_request_attachment_reference_name` varchar(255) NOT NULL,
  `mail_request_attachment_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `mail_request_attachment_mail_request_id` int(11) NOT NULL,
  PRIMARY KEY (`mail_request_attachment_id`),
  KEY `idx_mail_request_attachment_request` (`mail_request_attachment_mail_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_requests` (
  `mail_request_id` int(11) NOT NULL AUTO_INCREMENT,
  `mail_request_mailbox_id` int(11) NOT NULL,
  `mail_request_from_email` varchar(200) NOT NULL,
  `mail_request_from_name` varchar(200) DEFAULT NULL,
  `mail_request_subject` varchar(500) NOT NULL DEFAULT '',
  `mail_request_body` longtext DEFAULT NULL,
  `mail_request_ccs` text DEFAULT NULL,
  `mail_request_received_at` datetime NOT NULL,
  `mail_request_eml_reference_name` varchar(255) DEFAULT NULL,
  `mail_request_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `mail_request_converted_ticket_id` int(11) DEFAULT NULL,
  `mail_request_archived_at` datetime DEFAULT NULL,
  `mail_request_message_id` varchar(255) DEFAULT NULL,
  `mail_request_reason` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`mail_request_id`),
  KEY `idx_mail_request_pending` (`mail_request_archived_at`,`mail_request_mailbox_id`),
  KEY `idx_mail_request_message_id` (`mail_request_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_templates` (
  `mail_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `mail_template_event` varchar(40) NOT NULL,
  `mail_template_subject` varchar(500) NOT NULL DEFAULT '',
  `mail_template_body` mediumtext NOT NULL,
  `mail_template_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `mail_template_updated_at` datetime DEFAULT NULL,
  `mail_template_updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`mail_template_id`),
  UNIQUE KEY `uniq_mail_template_event` (`mail_template_event`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mailboxes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mailboxes` (
  `mailbox_id` int(11) NOT NULL AUTO_INCREMENT,
  `mailbox_name` varchar(200) NOT NULL,
  `mailbox_email` varchar(200) NOT NULL,
  `mailbox_from_name` varchar(200) DEFAULT NULL,
  `mailbox_type` varchar(20) NOT NULL DEFAULT 'standard_imap',
  `mailbox_imap_host` varchar(200) DEFAULT NULL,
  `mailbox_imap_port` int(5) DEFAULT NULL,
  `mailbox_imap_encryption` varchar(20) DEFAULT NULL,
  `mailbox_imap_username` varchar(200) DEFAULT NULL,
  `mailbox_imap_password_enc` text DEFAULT NULL,
  `mailbox_oauth_refresh_token_enc` text DEFAULT NULL,
  `mailbox_oauth_access_token_enc` text DEFAULT NULL,
  `mailbox_oauth_access_token_expires_at` datetime DEFAULT NULL,
  `mailbox_parse_unknown_senders` tinyint(1) NOT NULL DEFAULT 0,
  `mailbox_default_client_id` int(11) DEFAULT NULL,
  `mailbox_active` tinyint(1) NOT NULL DEFAULT 1,
  `mailbox_last_polled_at` datetime DEFAULT NULL,
  `mailbox_order` int(11) NOT NULL DEFAULT 0,
  `mailbox_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `mailbox_archived_at` datetime DEFAULT NULL,
  `mailbox_last_success_at` datetime DEFAULT NULL,
  `mailbox_last_error` varchar(500) DEFAULT NULL,
  `mailbox_last_error_at` datetime DEFAULT NULL,
  `mailbox_consecutive_failures` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`mailbox_id`),
  KEY `idx_mailbox_active` (`mailbox_active`,`mailbox_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_client_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_client_documents` (
  `client_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_url` varchar(512) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document` mediumtext NOT NULL,
  `first_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `fetched_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `last_error` varchar(100) DEFAULT NULL,
  `last_error_at` datetime DEFAULT NULL,
  PRIMARY KEY (`client_id`),
  KEY `idx_mcp_oauth_client_documents_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_clients` (
  `client_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `client_name` varchar(100) NOT NULL,
  `redirect_uris` text NOT NULL,
  `registration_type` varchar(10) NOT NULL DEFAULT 'dynamic',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_ip` varchar(64) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `disabled_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`client_id`),
  KEY `idx_mcp_oauth_clients_ip` (`created_ip`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_codes` (
  `code_hash` binary(32) NOT NULL,
  `client_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` int(11) NOT NULL,
  `redirect_uri` varchar(512) NOT NULL,
  `code_challenge` varchar(64) NOT NULL,
  `scope` varchar(100) NOT NULL,
  `resource` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`code_hash`),
  KEY `idx_mcp_oauth_codes_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_config` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` varchar(255) NOT NULL DEFAULT '',
  `setting_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_grants` (
  `grant_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` int(11) NOT NULL,
  `scope` varchar(100) NOT NULL,
  `resource` varchar(255) NOT NULL,
  `origin_code_hash` binary(32) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoke_reason` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`grant_id`),
  UNIQUE KEY `uniq_mcp_oauth_grant_code` (`origin_code_hash`),
  KEY `idx_mcp_oauth_grants_user` (`user_id`,`revoked_at`),
  KEY `idx_mcp_oauth_grants_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_oauth_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_oauth_tokens` (
  `token_hash` binary(32) NOT NULL,
  `grant_id` int(11) NOT NULL,
  `token_kind` varchar(10) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `idx_mcp_oauth_tokens_grant` (`grant_id`),
  KEY `idx_mcp_oauth_tokens_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dashboard_layouts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `dashboard_layouts` (
  `layout_user_id` int(11) NOT NULL,
  `layout_widgets` text DEFAULT NULL,
  `layout_updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`layout_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_pending_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_pending_actions` (
  `action_id` int(11) NOT NULL AUTO_INCREMENT,
  `requested_by` int(11) NOT NULL,
  `oauth_client_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `grant_id` int(11) NOT NULL DEFAULT 0,
  `tool` varchar(60) NOT NULL,
  `args_json` text NOT NULL,
  `args_hash` char(64) NOT NULL,
  `target_client_id` int(11) NOT NULL DEFAULT 0,
  `target_ticket_id` int(11) DEFAULT NULL,
  `status` enum('pending','approved','rejected','expired','executed','failed') NOT NULL DEFAULT 'pending',
  `idempotency_key` char(64) NOT NULL,
  `decided_by` int(11) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `executed_at` datetime DEFAULT NULL,
  `result_json` text DEFAULT NULL,
  `result_message` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`action_id`),
  UNIQUE KEY `uniq_mcp_pending_idempotency` (`idempotency_key`),
  KEY `idx_mcp_pending_status_expires` (`status`,`expires_at`),
  KEY `idx_mcp_pending_requester` (`requested_by`,`status`),
  KEY `idx_mcp_pending_client` (`target_client_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mcp_unlinked_identities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mcp_unlinked_identities` (
  `mcp_unlinked_id` int(11) NOT NULL AUTO_INCREMENT,
  `issuer` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `email` varchar(200) DEFAULT NULL,
  `display_name` varchar(200) DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 1,
  `first_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`mcp_unlinked_id`),
  UNIQUE KEY `uniq_mcp_identity` (`issuer`,`subject`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `modules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `modules` (
  `module_id` int(11) NOT NULL AUTO_INCREMENT,
  `module_name` varchar(200) NOT NULL,
  `module_description` varchar(200) DEFAULT NULL,
  PRIMARY KEY (`module_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `network_drives`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `network_drives` (
  `network_drive_id` int(11) NOT NULL AUTO_INCREMENT,
  `network_drive_client_id` int(11) NOT NULL DEFAULT 0,
  `network_drive_name` varchar(200) NOT NULL,
  `network_drive_letter` varchar(10) DEFAULT NULL,
  `network_drive_path` varchar(500) DEFAULT NULL,
  `network_drive_purpose` varchar(200) DEFAULT NULL,
  `network_drive_notes` text DEFAULT NULL,
  `network_drive_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `network_drive_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `network_drive_archived_at` datetime DEFAULT NULL,
  `network_drive_created_by` int(11) NOT NULL DEFAULT 0,
  `network_drive_updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`network_drive_id`),
  KEY `idx_network_drives_client_archived` (`network_drive_client_id`,`network_drive_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `networks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `networks` (
  `network_id` int(11) NOT NULL AUTO_INCREMENT,
  `network_name` varchar(200) NOT NULL,
  `network_description` text DEFAULT NULL,
  `network_vlan` int(11) DEFAULT NULL,
  `network` varchar(200) NOT NULL,
  `network_subnet` varchar(200) DEFAULT NULL,
  `network_gateway` varchar(200) NOT NULL,
  `network_primary_dns` varchar(200) DEFAULT NULL,
  `network_secondary_dns` varchar(200) DEFAULT NULL,
  `network_dhcp_range` varchar(200) DEFAULT NULL,
  `network_notes` text DEFAULT NULL,
  `network_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `network_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `network_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `network_archived_at` datetime DEFAULT NULL,
  `network_accessed_at` datetime DEFAULT NULL,
  `network_location_id` int(11) NOT NULL DEFAULT 0,
  `network_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`network_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL AUTO_INCREMENT,
  `notification_type` varchar(200) NOT NULL,
  `notification` varchar(1000) NOT NULL,
  `notification_action` varchar(250) DEFAULT NULL,
  `notification_timestamp` datetime NOT NULL DEFAULT current_timestamp(),
  `notification_dismissed_at` datetime DEFAULT NULL,
  `notification_dismissed_by` int(11) DEFAULT NULL,
  `notification_client_id` int(11) NOT NULL DEFAULT 0,
  `notification_user_id` int(11) NOT NULL DEFAULT 0,
  `notification_entity_id` int(11) DEFAULT 0,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_user_dismissed` (`notification_user_id`,`notification_dismissed_at`,`notification_timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `opportunities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `opportunities` (
  `opportunity_id` int(11) NOT NULL AUTO_INCREMENT,
  `opportunity_name` varchar(255) NOT NULL,
  `opportunity_client_id` int(11) DEFAULT NULL,
  `opportunity_contact_id` int(11) DEFAULT NULL,
  `opportunity_stage` varchar(40) NOT NULL DEFAULT 'Qualification',
  `opportunity_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `opportunity_probability` tinyint(4) NOT NULL DEFAULT 0,
  `opportunity_close_date` date DEFAULT NULL,
  `opportunity_status` varchar(12) NOT NULL DEFAULT 'open',
  `opportunity_owner` int(11) DEFAULT NULL,
  `opportunity_notes` text DEFAULT NULL,
  `opportunity_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `opportunity_updated_at` datetime DEFAULT NULL,
  `opportunity_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`opportunity_id`),
  KEY `opportunity_client_id` (`opportunity_client_id`),
  KEY `opportunity_stage` (`opportunity_stage`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_methods` (
  `payment_method_id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_method_name` varchar(200) NOT NULL,
  `payment_method_description` varchar(250) DEFAULT NULL,
  `payment_method_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payment_method_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`payment_method_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_providers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_providers` (
  `payment_provider_id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_provider_name` varchar(200) NOT NULL,
  `payment_provider_description` varchar(250) DEFAULT NULL,
  `payment_provider_public_key` varchar(250) DEFAULT NULL,
  `payment_provider_private_key` text DEFAULT NULL,
  `payment_provider_threshold` decimal(15,2) DEFAULT NULL,
  `payment_provider_active` tinyint(1) NOT NULL DEFAULT 1,
  `payment_provider_account` int(11) NOT NULL,
  `payment_provider_expense_vendor` int(11) NOT NULL DEFAULT 0,
  `payment_provider_expense_category` int(11) NOT NULL DEFAULT 0,
  `payment_provider_expense_percentage_fee` decimal(4,4) DEFAULT NULL,
  `payment_provider_expense_flat_fee` decimal(15,2) DEFAULT NULL,
  `payment_provider_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payment_provider_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payment_provider_webhook_secret` text DEFAULT NULL,
  PRIMARY KEY (`payment_provider_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payment_webhook_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payment_webhook_events` (
  `event_id` int(11) NOT NULL AUTO_INCREMENT,
  `event_provider_id` int(11) NOT NULL,
  `event_provider_ref` varchar(255) NOT NULL,
  `event_type` varchar(100) DEFAULT NULL,
  `event_status` enum('received','processed','ignored','error') NOT NULL DEFAULT 'received',
  `event_payload` longtext DEFAULT NULL,
  `event_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  UNIQUE KEY `uq_provider_ref` (`event_provider_id`,`event_provider_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_date` date NOT NULL,
  `payment_amount` decimal(15,2) NOT NULL,
  `payment_currency_code` varchar(10) NOT NULL,
  `payment_method` varchar(200) DEFAULT NULL,
  `payment_reference` varchar(200) DEFAULT NULL,
  `payment_provider_ref` varchar(200) DEFAULT NULL,
  `payment_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payment_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payment_archived_at` datetime DEFAULT NULL,
  `payment_account_id` int(11) NOT NULL,
  `payment_invoice_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uniq_payment_provider_ref` (`payment_provider_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_deduction_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_deduction_categories` (
  `payroll_deduction_category_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_deduction_category_name` varchar(100) NOT NULL,
  `payroll_deduction_category_description` varchar(255) DEFAULT NULL,
  `payroll_deduction_category_order` int(11) NOT NULL DEFAULT 0,
  `payroll_deduction_category_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`payroll_deduction_category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_employee_deductions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_employee_deductions` (
  `payroll_employee_deduction_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_employee_deduction_user_id` int(11) NOT NULL,
  `payroll_employee_deduction_category_id` int(11) NOT NULL,
  `payroll_employee_deduction_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_employee_deduction_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_employee_deduction_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payroll_employee_deduction_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`payroll_employee_deduction_id`),
  KEY `idx_payroll_employee_deduction_user` (`payroll_employee_deduction_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_hours_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_hours_entries` (
  `payroll_hours_entry_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_hours_entry_user_id` int(11) NOT NULL,
  `payroll_hours_entry_week_start_date` date NOT NULL,
  `payroll_hours_entry_worked_time` time NOT NULL DEFAULT '00:00:00',
  `payroll_hours_entry_source` enum('manual','api') NOT NULL DEFAULT 'manual',
  `payroll_hours_entry_note` varchar(255) DEFAULT NULL,
  `payroll_hours_entry_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_hours_entry_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`payroll_hours_entry_id`),
  UNIQUE KEY `uq_payroll_hours_entry` (`payroll_hours_entry_user_id`,`payroll_hours_entry_week_start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_job_hours_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_job_hours_entries` (
  `payroll_job_hours_entry_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_job_hours_entry_period_id` int(11) NOT NULL,
  `payroll_job_hours_entry_user_id` int(11) NOT NULL,
  `payroll_job_hours_entry_ticket_id` int(11) NOT NULL,
  `payroll_job_hours_entry_worked_time` time NOT NULL DEFAULT '00:00:00',
  `payroll_job_hours_entry_rate` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_job_hours_entry_note` varchar(255) DEFAULT NULL,
  `payroll_job_hours_entry_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_job_hours_entry_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`payroll_job_hours_entry_id`),
  KEY `idx_payroll_job_hours_entry_period` (`payroll_job_hours_entry_period_id`),
  KEY `idx_payroll_job_hours_entry_user` (`payroll_job_hours_entry_user_id`),
  KEY `idx_payroll_job_hours_entry_ticket` (`payroll_job_hours_entry_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_pay_rates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_pay_rates` (
  `payroll_pay_rate_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_pay_rate_user_id` int(11) NOT NULL,
  `payroll_pay_rate_type` enum('hourly','salary') NOT NULL DEFAULT 'hourly',
  `payroll_pay_rate_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_pay_rate_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_pay_rate_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payroll_pay_rate_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`payroll_pay_rate_id`),
  KEY `idx_payroll_pay_rate_user` (`payroll_pay_rate_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_periods` (
  `payroll_period_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_period_start_date` date NOT NULL,
  `payroll_period_end_date` date NOT NULL,
  `payroll_period_status` enum('open','locked') NOT NULL DEFAULT 'open',
  `payroll_period_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_period_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payroll_period_archived_at` datetime DEFAULT NULL,
  `payroll_period_live_key` varchar(21) GENERATED ALWAYS AS (if(`payroll_period_archived_at` is null,concat(`payroll_period_start_date`,'|',`payroll_period_end_date`),NULL)) STORED,
  PRIMARY KEY (`payroll_period_id`),
  UNIQUE KEY `uniq_payroll_period_live_key` (`payroll_period_live_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_run_line_item_deductions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_run_line_item_deductions` (
  `payroll_run_line_item_deduction_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_run_line_item_deduction_line_item_id` int(11) NOT NULL,
  `payroll_run_line_item_deduction_category_id` int(11) DEFAULT NULL,
  `payroll_run_line_item_deduction_category_name_snapshot` varchar(200) NOT NULL,
  `payroll_run_line_item_deduction_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`payroll_run_line_item_deduction_id`),
  KEY `idx_payroll_run_line_item_deduction_item` (`payroll_run_line_item_deduction_line_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_run_line_item_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_run_line_item_jobs` (
  `payroll_run_line_item_job_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_run_line_item_job_line_item_id` int(11) NOT NULL,
  `payroll_run_line_item_job_ticket_id` int(11) DEFAULT NULL,
  `payroll_run_line_item_job_ticket_label_snapshot` varchar(255) NOT NULL,
  `payroll_run_line_item_job_hours` decimal(7,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_job_rate` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_job_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`payroll_run_line_item_job_id`),
  KEY `idx_payroll_run_line_item_job_item` (`payroll_run_line_item_job_line_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_run_line_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_run_line_items` (
  `payroll_run_line_item_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_run_line_item_run_id` int(11) NOT NULL,
  `payroll_run_line_item_user_id` int(11) NOT NULL,
  `payroll_run_line_item_employee_name_snapshot` varchar(200) NOT NULL,
  `payroll_run_line_item_pay_type_snapshot` enum('hourly','salary') NOT NULL,
  `payroll_run_line_item_rate_snapshot` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_overtime_threshold_snapshot` decimal(6,2) NOT NULL DEFAULT 40.00,
  `payroll_run_line_item_overtime_multiplier_snapshot` decimal(4,2) NOT NULL DEFAULT 1.50,
  `payroll_run_line_item_regular_hours` decimal(7,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_overtime_hours` decimal(7,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_regular_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_overtime_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_gross_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_total_deductions` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_net_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_currency_code` varchar(200) NOT NULL DEFAULT 'USD',
  `payroll_run_line_item_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_run_line_item_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `payroll_run_line_item_job_hours` decimal(7,2) NOT NULL DEFAULT 0.00,
  `payroll_run_line_item_job_pay` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`payroll_run_line_item_id`),
  KEY `idx_payroll_run_line_item_run` (`payroll_run_line_item_run_id`),
  KEY `idx_payroll_run_line_item_user` (`payroll_run_line_item_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `payroll_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll_runs` (
  `payroll_run_id` int(11) NOT NULL AUTO_INCREMENT,
  `payroll_run_period_id` int(11) NOT NULL,
  `payroll_run_status` enum('draft','finalized') NOT NULL DEFAULT 'draft',
  `payroll_run_total_gross` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_total_deductions` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_total_net` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payroll_run_currency_code` varchar(200) NOT NULL DEFAULT 'USD',
  `payroll_run_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `payroll_run_created_by` int(11) NOT NULL,
  `payroll_run_finalized_at` datetime DEFAULT NULL,
  `payroll_run_finalized_by` int(11) DEFAULT NULL,
  `payroll_run_archived_at` datetime DEFAULT NULL,
  `payroll_run_live_period_id` int(11) GENERATED ALWAYS AS (if(`payroll_run_archived_at` is null,`payroll_run_period_id`,NULL)) STORED,
  PRIMARY KEY (`payroll_run_id`),
  UNIQUE KEY `uniq_payroll_run_live_period` (`payroll_run_live_period_id`),
  KEY `idx_payroll_run_period` (`payroll_run_period_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `platform_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `platform_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `printers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `printers` (
  `printer_id` int(11) NOT NULL AUTO_INCREMENT,
  `printer_client_id` int(11) NOT NULL DEFAULT 0,
  `printer_location_id` int(11) NOT NULL DEFAULT 0,
  `printer_name` varchar(200) NOT NULL,
  `printer_ip_address` varchar(200) DEFAULT NULL,
  `printer_physical_location` varchar(200) DEFAULT NULL,
  `printer_model` varchar(200) DEFAULT NULL,
  `printer_serial_number` varchar(200) DEFAULT NULL,
  `printer_mac_address` varchar(200) DEFAULT NULL,
  `printer_notes` text DEFAULT NULL,
  `printer_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `printer_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `printer_archived_at` datetime DEFAULT NULL,
  `printer_created_by` int(11) NOT NULL DEFAULT 0,
  `printer_updated_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`printer_id`),
  KEY `idx_printers_client_archived` (`printer_client_id`,`printer_archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `problems`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `problems` (
  `problem_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('open','investigating','resolved','closed') NOT NULL DEFAULT 'open',
  `change_problem_id` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`problem_id`),
  KEY `idx_problems_status` (`status`),
  KEY `idx_problems_change` (`change_problem_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_stock` (
  `stock_id` int(11) NOT NULL AUTO_INCREMENT,
  `stock_qty` int(11) NOT NULL,
  `stock_note` text DEFAULT NULL,
  `stock_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `stock_expense_id` int(11) DEFAULT NULL,
  `stock_item_id` int(11) DEFAULT NULL,
  `stock_product_id` int(11) NOT NULL,
  PRIMARY KEY (`stock_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `product_id` int(11) NOT NULL AUTO_INCREMENT,
  `product_name` varchar(200) NOT NULL,
  `product_type` enum('service','product') NOT NULL DEFAULT 'service',
  `product_description` text DEFAULT NULL,
  `product_code` varchar(200) DEFAULT NULL,
  `product_location` varchar(250) DEFAULT NULL,
  `product_price` decimal(15,2) NOT NULL,
  `product_currency_code` varchar(200) NOT NULL,
  `product_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `product_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `product_archived_at` datetime DEFAULT NULL,
  `product_tax_id` int(11) NOT NULL DEFAULT 0,
  `product_category_id` int(11) NOT NULL,
  PRIMARY KEY (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `project_milestones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `project_milestones` (
  `milestone_id` int(11) NOT NULL AUTO_INCREMENT,
  `milestone_project_id` int(11) NOT NULL,
  `milestone_name` varchar(255) NOT NULL,
  `milestone_description` text DEFAULT NULL,
  `milestone_due` date DEFAULT NULL,
  `milestone_order` int(11) NOT NULL DEFAULT 0,
  `milestone_status` varchar(30) NOT NULL DEFAULT 'open',
  `milestone_completed_at` datetime DEFAULT NULL,
  `milestone_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`milestone_id`),
  KEY `milestone_project_id` (`milestone_project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `project_task_dependencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `project_task_dependencies` (
  `dependency_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `predecessor_id` int(11) NOT NULL,
  `dependency_type` varchar(10) NOT NULL DEFAULT 'FS',
  PRIMARY KEY (`dependency_id`),
  UNIQUE KEY `task_id` (`task_id`,`predecessor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `project_template_ticket_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `project_template_ticket_templates` (
  `ticket_template_id` int(11) NOT NULL,
  `project_template_id` int(11) NOT NULL,
  `ticket_template_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ticket_template_id`,`project_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `project_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `project_templates` (
  `project_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `project_template_name` varchar(200) NOT NULL,
  `project_template_description` text DEFAULT NULL,
  `project_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `project_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `project_template_archived_at` datetime DEFAULT NULL,
  `project_template_default_contract_template_id` int(11) DEFAULT NULL,
  `project_template_is_onboarding` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`project_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `projects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `projects` (
  `project_id` int(11) NOT NULL AUTO_INCREMENT,
  `project_prefix` varchar(200) DEFAULT NULL,
  `project_number` int(11) NOT NULL DEFAULT 1,
  `project_name` varchar(255) NOT NULL,
  `project_description` mediumtext DEFAULT NULL,
  `project_due` date DEFAULT NULL,
  `project_manager` int(11) NOT NULL DEFAULT 0,
  `project_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `project_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `project_completed_at` datetime DEFAULT NULL,
  `project_archived_at` datetime DEFAULT NULL,
  `project_client_id` int(11) NOT NULL DEFAULT 0,
  `project_start` date DEFAULT NULL,
  `project_estimated_hours` decimal(10,2) DEFAULT NULL,
  `project_budget_amount` decimal(12,2) DEFAULT NULL,
  `project_hourly_rate` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quote_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quote_files` (
  `quote_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`quote_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `quote_files_ibfk_1` FOREIGN KEY (`quote_id`) REFERENCES `quotes` (`quote_id`) ON DELETE CASCADE,
  CONSTRAINT `quote_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quote_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quote_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(200) NOT NULL,
  `item_description` text DEFAULT NULL,
  `item_quantity` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_tax` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_order` int(11) NOT NULL DEFAULT 0,
  `item_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `item_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `item_archived_at` datetime DEFAULT NULL,
  `item_tax_id` int(11) NOT NULL DEFAULT 0,
  `item_product_id` int(11) NOT NULL DEFAULT 0,
  `item_quote_id` int(11) NOT NULL,
  PRIMARY KEY (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quotes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quotes` (
  `quote_id` int(11) NOT NULL AUTO_INCREMENT,
  `quote_prefix` varchar(200) DEFAULT NULL,
  `quote_number` int(11) NOT NULL,
  `quote_scope` varchar(255) DEFAULT NULL,
  `quote_status` varchar(200) NOT NULL,
  `quote_discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `quote_date` date NOT NULL,
  `quote_expire` date DEFAULT NULL,
  `quote_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `quote_currency_code` varchar(200) NOT NULL,
  `quote_note` text DEFAULT NULL,
  `quote_url_key` varchar(200) DEFAULT NULL,
  `quote_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `quote_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `quote_archived_at` datetime DEFAULT NULL,
  `quote_category_id` int(11) NOT NULL,
  `quote_client_id` int(11) NOT NULL,
  PRIMARY KEY (`quote_id`),
  UNIQUE KEY `uniq_quotes_prefix_number` (`quote_prefix`,`quote_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rack_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rack_units` (
  `unit_id` int(11) NOT NULL AUTO_INCREMENT,
  `unit_start_number` int(11) NOT NULL,
  `unit_end_number` int(11) NOT NULL,
  `unit_device` varchar(200) DEFAULT NULL,
  `unit_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `unit_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `unit_archived_at` datetime DEFAULT NULL,
  `unit_asset_id` int(11) DEFAULT NULL,
  `unit_rack_id` int(11) NOT NULL,
  PRIMARY KEY (`unit_id`),
  KEY `unit_rack_id` (`unit_rack_id`),
  CONSTRAINT `rack_units_ibfk_1` FOREIGN KEY (`unit_rack_id`) REFERENCES `racks` (`rack_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `racks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `racks` (
  `rack_id` int(11) NOT NULL AUTO_INCREMENT,
  `rack_name` varchar(200) NOT NULL,
  `rack_description` text DEFAULT NULL,
  `rack_model` varchar(200) DEFAULT NULL,
  `rack_depth` varchar(50) DEFAULT NULL,
  `rack_type` varchar(50) DEFAULT NULL,
  `rack_units` int(11) NOT NULL,
  `rack_photo` varchar(200) DEFAULT NULL,
  `rack_physical_location` varchar(200) DEFAULT NULL,
  `rack_notes` text DEFAULT NULL,
  `rack_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `rack_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `rack_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `rack_archived_at` datetime DEFAULT NULL,
  `rack_location_id` int(11) DEFAULT NULL,
  `rack_client_id` int(11) NOT NULL,
  PRIMARY KEY (`rack_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `records` (
  `record_id` int(11) NOT NULL AUTO_INCREMENT,
  `record_type` varchar(200) NOT NULL,
  `record` varchar(200) NOT NULL,
  `record_value` varchar(200) NOT NULL,
  `record_priority` int(11) DEFAULT NULL,
  `record_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `record_updated_at` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `record_archived_at` datetime DEFAULT NULL,
  `record_domain_id` int(11) NOT NULL,
  PRIMARY KEY (`record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recovery_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recovery_alerts` (
  `alert_key` varchar(120) NOT NULL,
  `alert_last_sent_at` datetime NOT NULL DEFAULT current_timestamp(),
  `alert_last_message` varchar(500) DEFAULT NULL,
  `alert_send_count` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`alert_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recovery_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recovery_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recovery_watch_overrides`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recovery_watch_overrides` (
  `override_id` int(11) NOT NULL AUTO_INCREMENT,
  `override_source` varchar(16) NOT NULL,
  `override_integration_id` int(11) NOT NULL,
  `override_muted` tinyint(1) NOT NULL DEFAULT 0,
  `override_expected_interval_s` int(11) DEFAULT NULL,
  `override_note` varchar(255) NOT NULL DEFAULT '',
  `override_updated_by` int(11) NOT NULL DEFAULT 0,
  `override_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`override_id`),
  UNIQUE KEY `uq_watch_override` (`override_source`,`override_integration_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_expenses` (
  `recurring_expense_id` int(11) NOT NULL AUTO_INCREMENT,
  `recurring_expense_frequency` tinyint(1) NOT NULL,
  `recurring_expense_day` tinyint(4) DEFAULT NULL,
  `recurring_expense_month` tinyint(4) DEFAULT NULL,
  `recurring_expense_last_sent` date DEFAULT NULL,
  `recurring_expense_next_date` date NOT NULL,
  `recurring_expense_status` tinyint(1) NOT NULL DEFAULT 1,
  `recurring_expense_description` mediumtext DEFAULT NULL,
  `recurring_expense_amount` decimal(15,2) NOT NULL,
  `recurring_expense_payment_method` varchar(200) DEFAULT NULL,
  `recurring_expense_reference` varchar(255) DEFAULT NULL,
  `recurring_expense_currency_code` varchar(200) NOT NULL,
  `recurring_expense_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recurring_expense_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `recurring_expense_archived_at` datetime DEFAULT NULL,
  `recurring_expense_vendor_id` int(11) NOT NULL,
  `recurring_expense_client_id` int(11) NOT NULL DEFAULT 0,
  `recurring_expense_category_id` int(11) NOT NULL,
  `recurring_expense_account_id` int(11) NOT NULL,
  PRIMARY KEY (`recurring_expense_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_invoice_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_invoice_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(200) NOT NULL,
  `item_description` text DEFAULT NULL,
  `item_quantity` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_tax` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `item_order` int(11) NOT NULL DEFAULT 0,
  `item_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `item_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `item_archived_at` datetime DEFAULT NULL,
  `item_tax_id` int(11) NOT NULL DEFAULT 0,
  `item_product_id` int(11) NOT NULL DEFAULT 0,
  `item_recurring_invoice_id` int(11) NOT NULL,
  `item_pax8_subscription_id` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`item_id`),
  KEY `idx_item_pax8_subscription` (`item_pax8_subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_invoices` (
  `recurring_invoice_id` int(11) NOT NULL AUTO_INCREMENT,
  `recurring_invoice_prefix` varchar(200) DEFAULT NULL,
  `recurring_invoice_number` int(11) NOT NULL,
  `recurring_invoice_scope` varchar(255) DEFAULT NULL,
  `recurring_invoice_frequency` varchar(200) NOT NULL,
  `recurring_invoice_last_sent` date DEFAULT NULL,
  `recurring_invoice_next_date` date NOT NULL,
  `recurring_invoice_status` int(1) NOT NULL,
  `recurring_invoice_discount_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `recurring_invoice_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `recurring_invoice_currency_code` varchar(200) NOT NULL,
  `recurring_invoice_note` text DEFAULT NULL,
  `recurring_invoice_email_notify` tinyint(1) NOT NULL DEFAULT 1,
  `recurring_invoice_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recurring_invoice_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `recurring_invoice_archived_at` datetime DEFAULT NULL,
  `recurring_invoice_category_id` int(11) NOT NULL,
  `recurring_invoice_client_id` int(11) NOT NULL,
  `recurring_invoice_contract_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`recurring_invoice_id`),
  KEY `idx_recurring_invoice_contract_id` (`recurring_invoice_contract_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_payments` (
  `recurring_payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `recurring_payment_currency_code` varchar(10) NOT NULL,
  `recurring_payment_method` varchar(200) NOT NULL,
  `recurring_payment_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recurring_payment_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `recurring_payment_archived_at` datetime DEFAULT NULL,
  `recurring_payment_account_id` int(11) NOT NULL,
  `recurring_payment_recurring_expense_id` int(11) NOT NULL DEFAULT 0,
  `recurring_payment_recurring_invoice_id` int(11) NOT NULL,
  `recurring_payment_saved_payment_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`recurring_payment_id`),
  KEY `fk_recurring_saved_payment` (`recurring_payment_saved_payment_id`),
  CONSTRAINT `fk_recurring_saved_payment` FOREIGN KEY (`recurring_payment_saved_payment_id`) REFERENCES `client_saved_payment_methods` (`saved_payment_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_ticket_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_ticket_assets` (
  `recurring_ticket_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  PRIMARY KEY (`recurring_ticket_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `recurring_ticket_assets_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `recurring_ticket_assets_ibfk_2` FOREIGN KEY (`recurring_ticket_id`) REFERENCES `recurring_tickets` (`recurring_ticket_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `recurring_tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recurring_tickets` (
  `recurring_ticket_id` int(11) NOT NULL AUTO_INCREMENT,
  `recurring_ticket_category` varchar(200) DEFAULT NULL,
  `recurring_ticket_subject` varchar(500) NOT NULL,
  `recurring_ticket_details` longtext NOT NULL,
  `recurring_ticket_priority` varchar(200) DEFAULT NULL,
  `recurring_ticket_frequency` varchar(10) NOT NULL,
  `recurring_ticket_billable` tinyint(1) NOT NULL DEFAULT 0,
  `recurring_ticket_start_date` date NOT NULL,
  `recurring_ticket_next_run` date NOT NULL,
  `recurring_ticket_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `recurring_ticket_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `recurring_ticket_created_by` int(11) NOT NULL DEFAULT 0,
  `recurring_ticket_assigned_to` int(11) NOT NULL DEFAULT 0,
  `recurring_ticket_client_id` int(11) NOT NULL DEFAULT 0,
  `recurring_ticket_contact_id` int(11) NOT NULL DEFAULT 0,
  `recurring_ticket_asset_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`recurring_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `remember_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `remember_tokens` (
  `remember_token_id` int(11) NOT NULL AUTO_INCREMENT,
  `remember_token_token` varchar(255) NOT NULL,
  `remember_token_user_id` int(11) NOT NULL,
  `remember_token_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`remember_token_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_schedules` (
  `schedule_id` int(11) NOT NULL AUTO_INCREMENT,
  `schedule_report` varchar(60) NOT NULL,
  `schedule_frequency` varchar(20) NOT NULL,
  `schedule_recipients` text DEFAULT NULL,
  `schedule_last_sent` datetime DEFAULT NULL,
  `schedule_active` tinyint(4) DEFAULT 1,
  `schedule_created_at` datetime DEFAULT current_timestamp(),
  `schedule_created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`schedule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `restore_drill_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `restore_drill_log` (
  `drill_id` int(11) NOT NULL AUTO_INCREMENT,
  `drill_started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `drill_finished_at` datetime DEFAULT NULL,
  `drill_trigger` varchar(20) NOT NULL DEFAULT 'cron',
  `drill_backup_kind` varchar(20) DEFAULT NULL,
  `drill_backup_file` varchar(255) DEFAULT NULL,
  `drill_status` varchar(20) NOT NULL DEFAULT 'running',
  `drill_message` varchar(500) DEFAULT NULL,
  `drill_restore_seconds` decimal(10,2) DEFAULT NULL,
  `drill_total_seconds` decimal(10,2) DEFAULT NULL,
  `drill_scratch_db` varchar(64) DEFAULT NULL,
  `drill_cleanup_ok` tinyint(1) DEFAULT NULL,
  `drill_checks` mediumtext DEFAULT NULL,
  PRIMARY KEY (`drill_id`),
  KEY `idx_restore_drill_started` (`drill_started_at`),
  KEY `idx_restore_drill_status` (`drill_status`,`drill_finished_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `revenues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `revenues` (
  `revenue_id` int(11) NOT NULL AUTO_INCREMENT,
  `revenue_date` date NOT NULL,
  `revenue_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `revenue_currency_code` varchar(200) NOT NULL,
  `revenue_payment_method` varchar(200) DEFAULT NULL,
  `revenue_reference` varchar(200) DEFAULT NULL,
  `revenue_description` varchar(200) DEFAULT NULL,
  `revenue_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `revenue_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `revenue_archived_at` datetime DEFAULT NULL,
  `revenue_category_id` int(11) NOT NULL DEFAULT 0,
  `revenue_account_id` int(11) NOT NULL,
  `revenue_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`revenue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rivet_core_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rivet_core_migrations` (
  `migration_id` varchar(100) NOT NULL,
  `applied_at` datetime NOT NULL,
  PRIMARY KEY (`migration_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
--
-- RivetCore migrations 0050 (rc.68), 0051 (rc.70), 0053/0054 (rc.76): per-client remote session policy, Rivet Console codes/sessions/settings,
-- rmm_hardening_settings (+ its id=1 row) and the offline agent release signatures. 0052 is the verify_json columns above; 0055 only repairs interim installs.
--

DROP TABLE IF EXISTS `rmm_agent_release_sigs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_agent_release_sigs` (
  `binary_id` int(11) NOT NULL,
  `os` varchar(8) NOT NULL,
  `arch` varchar(8) NOT NULL,
  `release_signature` varchar(128) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`binary_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_client_remote_policy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_client_remote_policy` (
  `client_id` int(11) NOT NULL,
  `policy` varchar(10) NOT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_client_remote_provider`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_client_remote_provider` (
  `client_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_client_storage_scan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_client_storage_scan` (
  `client_id` int(11) NOT NULL,
  `scan_enabled` tinyint(4) NOT NULL DEFAULT 1,
  `interval_days` smallint(6) NOT NULL DEFAULT 7,
  `warn_pct` tinyint(4) NOT NULL DEFAULT 90,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_console_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_console_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `public_url` varchar(255) NOT NULL DEFAULT '',
  `min_version` varchar(20) NOT NULL DEFAULT '',
  `log_file_paths` tinyint(1) NOT NULL DEFAULT 0,
  `cookie_once` tinyint(1) NOT NULL DEFAULT 1,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_console_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_console_codes` (
  `code_hash` char(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_name` varchar(100) NOT NULL DEFAULT '',
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `asset_id` int(11) NOT NULL DEFAULT 0,
  `node_id` varchar(150) NOT NULL,
  `kind` varchar(12) NOT NULL,
  `mode` varchar(12) NOT NULL DEFAULT 'standard',
  `session_id` char(16) NOT NULL,
  `ip_hash` char(64) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`code_hash`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_device` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_console_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_console_sessions` (
  `session_id` char(16) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_name` varchar(100) NOT NULL DEFAULT '',
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `asset_id` int(11) NOT NULL DEFAULT 0,
  `node_id` varchar(150) NOT NULL,
  `kind` varchar(12) NOT NULL,
  `started_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `token_expires_at` datetime NOT NULL,
  `hard_expires_at` datetime NOT NULL,
  `events_count` int(11) NOT NULL DEFAULT 0,
  `truncated` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`session_id`),
  UNIQUE KEY `uniq_token` (`token_hash`),
  KEY `idx_started` (`started_at`),
  KEY `idx_device` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hardening_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hardening_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `mesh_token_ttl_exact` tinyint(1) NOT NULL DEFAULT 0,
  `signed_config` tinyint(1) NOT NULL DEFAULT 0,
  `release_rollover_json` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
INSERT IGNORE INTO `rmm_hardening_settings` (`id`) VALUES (1);
--
-- RivetCore migrations 0056 (execution contexts and the approval chain: the columns above, rmm_exec_policy with its id-0 row, exec_approval_enforcement default 0)
-- and 0057 (rmm_exec_suspensions), rc.80. RMM execution security hardening; every behaviour behind them is off until an administrator turns it on.
--
DROP TABLE IF EXISTS `rmm_exec_policy`;
CREATE TABLE `rmm_exec_policy` (
  `client_id` int(11) NOT NULL,
  `restricted_approval` varchar(12) DEFAULT NULL,
  `current_user_approval` varchar(12) DEFAULT NULL,
  `allow_admin_self_approval` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT NULL,
  `exec_approval_enforcement` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
INSERT IGNORE INTO `rmm_exec_policy` (client_id, restricted_approval, current_user_approval, allow_admin_self_approval, updated_by, exec_approval_enforcement) VALUES (0, 'none', 'none', 0, 0, 0);
DROP TABLE IF EXISTS `rmm_exec_suspensions`;
CREATE TABLE `rmm_exec_suspensions` (
  `suspension_id` int(11) NOT NULL AUTO_INCREMENT,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `active_scope` varchar(40) DEFAULT NULL,
  `reason` varchar(500) NOT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `cancelled_jobs` int(11) NOT NULL DEFAULT 0,
  `lifted_by` int(11) DEFAULT NULL,
  `lifted_at` datetime DEFAULT NULL,
  `lift_reason` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`suspension_id`),
  UNIQUE KEY `uniq_active_scope` (`active_scope`),
  KEY `idx_client_created` (`client_id`,`created_at`),
  KEY `idx_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `rmm_alert_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_alert_meta` (
  `meta_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `alert_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `check_key` varchar(100) NOT NULL,
  `episode` int(11) NOT NULL,
  `group_key` varchar(120) NOT NULL DEFAULT '',
  `severity` varchar(4) NOT NULL DEFAULT 'warn',
  `state` varchar(14) NOT NULL DEFAULT 'open',
  `message` varchar(500) NOT NULL DEFAULT '',
  `opened_at` datetime NOT NULL,
  `acked_by` int(11) DEFAULT NULL,
  `acked_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `resolve_reason` varchar(20) DEFAULT NULL,
  `policy_id` int(11) DEFAULT NULL,
  `esc_step` int(11) NOT NULL DEFAULT 0,
  `esc_count` int(11) NOT NULL DEFAULT 0,
  `esc_attempts` int(11) NOT NULL DEFAULT 0,
  `esc_next_at` datetime DEFAULT NULL,
  `last_notified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`meta_id`),
  UNIQUE KEY `uniq_episode` (`device_id`,`check_key`,`episode`),
  KEY `idx_alert` (`alert_id`),
  KEY `idx_escalation` (`state`,`esc_next_at`),
  KEY `idx_client_opened` (`client_id`,`opened_at`),
  KEY `idx_opened` (`opened_at`),
  KEY `idx_group` (`group_key`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_alerting_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_alerting_settings` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `storm_global_max` int(11) NOT NULL DEFAULT 500,
  `storm_global_window_s` int(11) NOT NULL DEFAULT 600,
  `storm_client_max` int(11) NOT NULL DEFAULT 100,
  `storm_client_window_s` int(11) NOT NULL DEFAULT 600,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_alert_ticket_routes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_alert_ticket_routes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `match_type` enum('severity','source','check_prefix') NOT NULL,
  `match_value` varchar(64) NOT NULL,
  `category_id` int(11) NOT NULL,
  `board_id` int(11) DEFAULT NULL,
  `priority` varchar(10) DEFAULT NULL,
  `sort` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_match` (`match_type`,`match_value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_alerts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `integration_id` int(11) NOT NULL,
  `tactical_alert_id` varchar(200) DEFAULT NULL,
  `severity` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'new',
  `message` text DEFAULT NULL,
  `acknowledged_by` int(11) DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `raw_data_json` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `ticket_id` int(11) DEFAULT NULL,
  `automation_processed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_integration_alert` (`integration_id`,`tactical_alert_id`),
  KEY `asset_id` (`asset_id`),
  KEY `client_id` (`client_id`),
  KEY `tactical_alert_id` (`tactical_alert_id`),
  KEY `ticket_id` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_approvals` (
  `approval_id` int(11) NOT NULL AUTO_INCREMENT,
  `kind` varchar(12) NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'pending_approval',
  `summary` varchar(300) NOT NULL DEFAULT '',
  `request_json` mediumtext NOT NULL,
  `request_sha256` char(64) NOT NULL,
  `device_count` int(11) NOT NULL DEFAULT 0,
  `script_id` int(11) DEFAULT NULL,
  `script_version` int(11) DEFAULT NULL,
  `requested_by` int(11) NOT NULL,
  `requested_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `decided_by` int(11) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(300) NOT NULL DEFAULT '',
  `result_json` text DEFAULT NULL,
  `execution_context` varchar(16) NOT NULL DEFAULT 'system',
  `chain` varchar(16) NOT NULL DEFAULT 'single',
  `stage` tinyint(4) NOT NULL DEFAULT 0,
  `steps_json` text DEFAULT NULL,
  PRIMARY KEY (`approval_id`),
  KEY `idx_state` (`state`,`expires_at`),
  KEY `idx_requested` (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_cache` (
  `cache_key` varchar(100) NOT NULL,
  `cache_value` mediumtext NOT NULL,
  `fresh_until` datetime NOT NULL,
  `stale_until` datetime NOT NULL,
  `refresh_until` datetime DEFAULT NULL,
  PRIMARY KEY (`cache_key`),
  KEY `idx_stale` (`stale_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_check_deployments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_check_deployments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `policy_id` int(11) NOT NULL,
  `link_id` int(11) NOT NULL,
  `tactical_check_id` varchar(100) DEFAULT NULL,
  `deployed_at` datetime DEFAULT current_timestamp(),
  `status` varchar(20) NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `policy_link` (`policy_id`,`link_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_check_eval`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_check_eval` (
  `device_id` int(11) NOT NULL,
  `check_key` varchar(100) NOT NULL,
  `tier` varchar(4) NOT NULL DEFAULT 'ok',
  `cand_tier` varchar(4) NOT NULL DEFAULT 'ok',
  `cand_since` datetime DEFAULT NULL,
  `cand_count` int(11) NOT NULL DEFAULT 0,
  `last_reading` double DEFAULT NULL,
  `flap_bits` bigint(20) NOT NULL DEFAULT 0,
  `flap_n` int(11) NOT NULL DEFAULT 0,
  `flapping` tinyint(1) NOT NULL DEFAULT 0,
  `override_json` text DEFAULT NULL,
  `override_by` int(11) NOT NULL DEFAULT 0,
  `override_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`,`check_key`),
  KEY `idx_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_check_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_check_policies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `platform` varchar(20) NOT NULL DEFAULT 'any',
  `check_type` varchar(50) NOT NULL,
  `warning_threshold` int(11) DEFAULT NULL,
  `critical_threshold` int(11) DEFAULT NULL,
  `check_interval` int(11) NOT NULL DEFAULT 120,
  `check_params` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_custom_field_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_custom_field_values` (
  `field_id` int(11) NOT NULL,
  `scope_id` int(11) NOT NULL,
  `value_text` varchar(2000) DEFAULT NULL,
  `value_enc` text DEFAULT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`field_id`,`scope_id`),
  KEY `idx_scope` (`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_custom_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_custom_fields` (
  `field_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  `scope` varchar(8) NOT NULL,
  `type` varchar(8) NOT NULL,
  `options_json` text DEFAULT NULL,
  `default_value` varchar(500) DEFAULT NULL,
  `description` varchar(300) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`field_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_deploy_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_deploy_state` (
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `evaluated_at` datetime DEFAULT NULL,
  `detect_requested_at` datetime DEFAULT NULL,
  `detected_at` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`),
  KEY `idx_evaluated` (`evaluated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_apps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_apps` (
  `device_id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `source` varchar(8) NOT NULL DEFAULT 'auto',
  `token_id` int(11) DEFAULT NULL,
  `selected_by` int(11) DEFAULT NULL,
  `install_order` int(11) NOT NULL DEFAULT 100,
  `required` tinyint(1) NOT NULL DEFAULT 0,
  `status` varchar(10) NOT NULL DEFAULT 'queued',
  `reason` varchar(200) NOT NULL DEFAULT '',
  `version_id` int(11) DEFAULT NULL,
  `job_id` char(36) DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `planned_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`,`package_id`),
  KEY `idx_open` (`status`,`device_id`),
  KEY `idx_package` (`package_id`,`status`),
  KEY `idx_job` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_checkset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_checkset` (
  `device_id` int(11) NOT NULL,
  `set_hash` char(16) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_parents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_parents` (
  `device_id` int(11) NOT NULL,
  `parent_device_id` int(11) NOT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`),
  KEY `idx_parent` (`parent_device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_software`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_software` (
  `device_id` int(11) NOT NULL,
  `software_key` char(40) NOT NULL,
  `name` varchar(200) NOT NULL,
  `source` varchar(12) NOT NULL,
  `version` varchar(100) NOT NULL DEFAULT '',
  `publisher` varchar(200) NOT NULL DEFAULT '',
  `installed_on` date DEFAULT NULL,
  `first_seen_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `removed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`,`software_key`),
  KEY `idx_name` (`name`,`device_id`),
  KEY `idx_removed` (`removed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_state` (
  `device_id` int(11) NOT NULL,
  `platform` varchar(20) DEFAULT NULL,
  `capabilities_json` text DEFAULT NULL,
  `presence` varchar(8) DEFAULT NULL,
  `presence_at` datetime DEFAULT NULL,
  `software_hash` char(64) DEFAULT NULL,
  `software_count` int(11) DEFAULT NULL,
  `software_at` datetime DEFAULT NULL,
  `software_full_at` datetime DEFAULT NULL,
  `software_resync` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`device_id`),
  KEY `idx_presence` (`presence`,`presence_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_device_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_device_tags` (
  `device_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  `source` varchar(10) NOT NULL DEFAULT 'manual',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`device_id`,`tag_id`),
  KEY `idx_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_escalation_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_escalation_policies` (
  `policy_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `scope_type` varchar(8) NOT NULL DEFAULT 'all',
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `min_severity` varchar(4) NOT NULL DEFAULT 'warn',
  `repeat_every_min` int(11) NOT NULL DEFAULT 0,
  `repeat_max` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`policy_id`),
  UNIQUE KEY `uniq_name` (`name`),
  KEY `idx_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_escalation_steps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_escalation_steps` (
  `policy_id` int(11) NOT NULL,
  `step_no` int(11) NOT NULL,
  `after_min` int(11) NOT NULL DEFAULT 0,
  `targets_json` text NOT NULL,
  PRIMARY KEY (`policy_id`,`step_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_group_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_group_devices` (
  `group_id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`group_id`,`device_id`),
  KEY `idx_device` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_group_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_group_tags` (
  `group_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL,
  PRIMARY KEY (`group_id`,`tag_id`),
  KEY `idx_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_groups` (
  `group_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(200) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`group_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hosted_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hosted_files` (
  `file_id` int(11) NOT NULL AUTO_INCREMENT,
  `filename` varchar(100) NOT NULL DEFAULT '',
  `storage_name` char(36) NOT NULL,
  `sha256` char(64) NOT NULL,
  `size_bytes` bigint(20) NOT NULL,
  `uploaded_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `verified_fp` varchar(64) NOT NULL DEFAULT '',
  PRIMARY KEY (`file_id`),
  UNIQUE KEY `uniq_storage` (`storage_name`),
  KEY `idx_sha` (`sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hosted_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hosted_grants` (
  `job_id` char(36) NOT NULL,
  `file_id` int(11) NOT NULL,
  `secret_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`job_id`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hypervisor_hosts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hypervisor_hosts` (
  `device_id` int(11) NOT NULL,
  `platform` varchar(12) NOT NULL,
  `version` varchar(60) NOT NULL DEFAULT '',
  `cluster_name` varchar(100) NOT NULL DEFAULT '',
  `quorate` tinyint(4) DEFAULT NULL,
  `cluster_nodes_json` text DEFAULT NULL,
  `failed_groups` int(11) NOT NULL DEFAULT 0,
  `vm_count` int(11) NOT NULL DEFAULT 0,
  `truncated` tinyint(4) NOT NULL DEFAULT 0,
  `cfg_version` varchar(16) NOT NULL DEFAULT '',
  `last_collected_at` datetime DEFAULT NULL,
  `last_full_at` datetime DEFAULT NULL,
  `last_report_at` datetime DEFAULT NULL,
  `error` varchar(300) NOT NULL DEFAULT '',
  `ignored` tinyint(4) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`),
  KEY `idx_platform` (`platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hypervisor_storage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hypervisor_storage` (
  `device_id` int(11) NOT NULL,
  `name` varchar(48) NOT NULL,
  `type` varchar(24) NOT NULL DEFAULT '',
  `total_bytes` bigint(20) NOT NULL DEFAULT 0,
  `used_bytes` bigint(20) NOT NULL DEFAULT 0,
  `health` varchar(8) NOT NULL DEFAULT 'unknown',
  `shared` tinyint(4) NOT NULL DEFAULT 0,
  `last_seen_at` datetime NOT NULL,
  `missing_since` datetime DEFAULT NULL,
  PRIMARY KEY (`device_id`,`name`),
  KEY `idx_missing` (`missing_since`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hypervisor_vm_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hypervisor_vm_history` (
  `history_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `vm_id` bigint(20) NOT NULL,
  `device_id` int(11) NOT NULL,
  `at` datetime NOT NULL,
  `from_state` varchar(14) NOT NULL DEFAULT '',
  `to_state` varchar(14) NOT NULL DEFAULT '',
  PRIMARY KEY (`history_id`),
  KEY `idx_vm` (`vm_id`,`history_id`),
  KEY `idx_device` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hypervisor_vms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hypervisor_vms` (
  `vm_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `vm_key` varchar(64) NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT '',
  `type` varchar(8) NOT NULL DEFAULT '',
  `state` varchar(14) NOT NULL DEFAULT 'unknown',
  `state_changed_at` datetime DEFAULT NULL,
  `node` varchar(64) NOT NULL DEFAULT '',
  `cpus` int(11) NOT NULL DEFAULT 0,
  `cpu_pct` decimal(4,1) DEFAULT NULL,
  `mem_bytes` bigint(20) DEFAULT NULL,
  `mem_max_bytes` bigint(20) DEFAULT NULL,
  `disk_bytes` bigint(20) DEFAULT NULL,
  `disk_used_bytes` bigint(20) DEFAULT NULL,
  `uptime_s` bigint(20) DEFAULT NULL,
  `template` tinyint(4) NOT NULL DEFAULT 0,
  `tags` varchar(300) NOT NULL DEFAULT '',
  `snapshot_count` int(11) DEFAULT NULL,
  `oldest_snapshot_at` datetime DEFAULT NULL,
  `last_backup_at` datetime DEFAULT NULL,
  `last_backup_result` varchar(8) DEFAULT NULL,
  `backup_covered` tinyint(4) DEFAULT NULL,
  `guest_agent` tinyint(4) DEFAULT NULL,
  `replication` varchar(10) NOT NULL DEFAULT '',
  `ignored` tinyint(4) NOT NULL DEFAULT 0,
  `ignored_reason` varchar(200) NOT NULL DEFAULT '',
  `ignored_by` int(11) NOT NULL DEFAULT 0,
  `ignored_at` datetime DEFAULT NULL,
  `first_seen_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `missing_since` datetime DEFAULT NULL,
  PRIMARY KEY (`vm_id`),
  UNIQUE KEY `uq_device_vm` (`device_id`,`vm_key`),
  KEY `idx_name` (`name`),
  KEY `idx_state` (`state`),
  KEY `idx_missing` (`missing_since`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_installer_apps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_installer_apps` (
  `token_id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `selected_by` int(11) NOT NULL DEFAULT 0,
  `selected_at` datetime NOT NULL,
  PRIMARY KEY (`token_id`,`package_id`),
  KEY `idx_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_integrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_integrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'tactical_rmm',
  `api_url` varchar(500) NOT NULL,
  `web_url` varchar(500) DEFAULT NULL,
  `default_client_id` int(11) DEFAULT NULL,
  `api_key_enc` text NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_job_extra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_job_extra` (
  `job_id` char(36) NOT NULL,
  `device_id` int(11) NOT NULL DEFAULT 0,
  `script_id` int(11) DEFAULT NULL,
  `script_version` int(11) DEFAULT NULL,
  `schedule_id` int(11) DEFAULT NULL,
  `run_id` bigint(20) DEFAULT NULL,
  `approval_id` int(11) DEFAULT NULL,
  `idem_key` char(64) DEFAULT NULL,
  `secret_params_enc` mediumtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job_id`),
  UNIQUE KEY `uniq_idem` (`idem_key`),
  KEY `idx_schedule_device` (`schedule_id`,`device_id`,`created_at`),
  KEY `idx_script` (`script_id`,`created_at`),
  KEY `idx_created` (`created_at`),
  KEY `idx_secret` (`secret_params_enc`(8))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_maintenance_windows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_maintenance_windows` (
  `window_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `mode` varchar(8) NOT NULL DEFAULT 'mute',
  `scope_type` varchar(8) NOT NULL DEFAULT 'all',
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `kind` varchar(10) NOT NULL DEFAULT 'once',
  `timezone` varchar(64) NOT NULL DEFAULT 'UTC',
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `recur_freq` varchar(8) DEFAULT NULL,
  `recur_interval` int(11) NOT NULL DEFAULT 1,
  `recur_days` varchar(120) NOT NULL DEFAULT '',
  `local_start` char(5) NOT NULL DEFAULT '00:00',
  `duration_min` int(11) NOT NULL DEFAULT 60,
  `recur_from` date DEFAULT NULL,
  `recur_until` date DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `active_since` datetime DEFAULT NULL,
  `note` varchar(300) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`window_id`),
  KEY `idx_enabled` (`enabled`),
  KEY `idx_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_mesh_after_approval`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_mesh_after_approval` (
  `device_id` int(11) NOT NULL,
  `token_id` int(11) NOT NULL,
  `state` varchar(12) NOT NULL DEFAULT 'waiting',
  `reason` varchar(240) NOT NULL DEFAULT '',
  `job_id` varchar(36) DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `planned_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`),
  KEY `state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_metric_daily`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_metric_daily` (
  `asset_id` int(11) NOT NULL,
  `metric_key` varchar(64) NOT NULL,
  `instance` varchar(64) NOT NULL DEFAULT '',
  `day_start` datetime NOT NULL,
  `samples` int(10) unsigned NOT NULL DEFAULT 0,
  `sum_value` double NOT NULL DEFAULT 0,
  `min_value` double NOT NULL,
  `max_value` double NOT NULL,
  PRIMARY KEY (`asset_id`,`metric_key`,`instance`,`day_start`),
  KEY `idx_day` (`day_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_metric_hourly`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_metric_hourly` (
  `asset_id` int(11) NOT NULL,
  `metric_key` varchar(64) NOT NULL,
  `instance` varchar(64) NOT NULL DEFAULT '',
  `hour_start` datetime NOT NULL,
  `samples` int(10) unsigned NOT NULL DEFAULT 0,
  `sum_value` double NOT NULL DEFAULT 0,
  `min_value` double NOT NULL,
  `max_value` double NOT NULL,
  PRIMARY KEY (`asset_id`,`metric_key`,`instance`,`hour_start`),
  KEY `idx_hour` (`hour_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_metric_latest`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_metric_latest` (
  `asset_id` int(11) NOT NULL,
  `metric_key` varchar(64) NOT NULL,
  `instance` varchar(64) NOT NULL DEFAULT '',
  `value` double NOT NULL,
  `label` varchar(64) DEFAULT NULL,
  `sampled_at` datetime NOT NULL,
  PRIMARY KEY (`asset_id`,`metric_key`,`instance`),
  KEY `idx_sampled` (`sampled_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_metric_outbox`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_metric_outbox` (
  `outbox_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `points` int(11) NOT NULL DEFAULT 0,
  `payload` mediumtext NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `next_attempt_at` datetime NOT NULL DEFAULT current_timestamp(),
  `lease_until` datetime DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`outbox_id`),
  KEY `idx_due` (`next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_assignments` (
  `assignment_id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `version_id` int(11) DEFAULT NULL,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `action` varchar(9) NOT NULL DEFAULT 'install',
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `approval_id` int(11) DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uniq_package_scope` (`package_id`,`scope_type`,`scope_id`),
  KEY `idx_scope` (`scope_type`,`scope_id`,`enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_auto`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_auto` (
  `package_id` int(11) NOT NULL,
  `scope` varchar(8) NOT NULL DEFAULT 'off',
  `os_filter` varchar(8) NOT NULL DEFAULT '',
  `install_order` int(11) NOT NULL DEFAULT 100,
  `required` tinyint(1) NOT NULL DEFAULT 0,
  `set_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`package_id`),
  KEY `idx_scope` (`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_auto_clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_auto_clients` (
  `package_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`package_id`,`client_id`,`location_id`),
  KEY `idx_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_history` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `package_id` int(11) NOT NULL,
  `version_id` int(11) DEFAULT NULL,
  `action` varchar(9) NOT NULL,
  `mode` varchar(8) NOT NULL,
  `result` varchar(18) NOT NULL,
  `code` varchar(40) NOT NULL DEFAULT '',
  `detail` varchar(200) NOT NULL DEFAULT '',
  `version` varchar(64) NOT NULL DEFAULT '',
  `at` datetime NOT NULL,
  `job_id` char(36) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_device_at` (`device_id`,`at`),
  KEY `idx_client_at` (`client_id`,`at`),
  KEY `idx_package_at` (`package_id`,`at`),
  KEY `idx_job` (`job_id`),
  KEY `idx_at` (`at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_installs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_installs` (
  `device_id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `expected_action` varchar(9) DEFAULT NULL,
  `expected_version_id` int(11) DEFAULT NULL,
  `assignment_id` int(11) DEFAULT NULL,
  `ring` varchar(40) NOT NULL DEFAULT '',
  `expected_since` datetime DEFAULT NULL,
  `installed` tinyint(1) DEFAULT NULL,
  `installed_version` varchar(64) NOT NULL DEFAULT '',
  `satisfied` tinyint(1) DEFAULT NULL,
  `detected_at` datetime DEFAULT NULL,
  `last_action` varchar(9) NOT NULL DEFAULT '',
  `last_result` varchar(18) NOT NULL DEFAULT '',
  `last_code` varchar(40) NOT NULL DEFAULT '',
  `last_detail` varchar(200) NOT NULL DEFAULT '',
  `last_job_id` char(36) DEFAULT NULL,
  `last_attempt_at` datetime DEFAULT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `fail_count` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`,`package_id`),
  KEY `idx_client_package` (`client_id`,`package_id`,`expected_action`),
  KEY `idx_package` (`package_id`,`expected_action`,`satisfied`),
  KEY `idx_detected` (`detected_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_jobs` (
  `job_id` char(36) NOT NULL,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `type` varchar(16) NOT NULL,
  `package_id` int(11) DEFAULT NULL,
  `version_id` int(11) DEFAULT NULL,
  `action` varchar(9) NOT NULL DEFAULT '',
  `mode` varchar(8) NOT NULL DEFAULT '',
  `keys_json` text DEFAULT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'manual',
  `idem_key` char(64) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `applied_at` datetime DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  UNIQUE KEY `uniq_idem` (`idem_key`),
  KEY `idx_device_type` (`device_id`,`type`,`applied_at`),
  KEY `idx_applied` (`applied_at`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_params`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_params` (
  `package_id` int(11) NOT NULL,
  `scope_type` varchar(8) NOT NULL,
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `name` varchar(30) NOT NULL,
  `value_enc` text NOT NULL,
  `set_by` int(11) NOT NULL DEFAULT 0,
  `set_at` datetime NOT NULL,
  PRIMARY KEY (`package_id`,`scope_type`,`scope_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_package_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_package_versions` (
  `version_id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `version` varchar(64) NOT NULL,
  `os` varchar(10) NOT NULL,
  `fmt` varchar(4) NOT NULL,
  `pkg_name` varchar(100) NOT NULL DEFAULT '',
  `pin_version` tinyint(1) NOT NULL DEFAULT 0,
  `url` varchar(600) NOT NULL DEFAULT '',
  `sha256` char(64) NOT NULL DEFAULT '',
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `silent_args` varchar(200) NOT NULL DEFAULT '',
  `product_code` varchar(40) NOT NULL DEFAULT '',
  `detect_kind` varchar(16) NOT NULL DEFAULT '',
  `detect_value` varchar(120) NOT NULL DEFAULT '',
  `detect_min` varchar(64) NOT NULL DEFAULT '',
  `retired` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`version_id`),
  UNIQUE KEY `uniq_package_version` (`package_id`,`os`,`fmt`,`version`),
  KEY `idx_package_os` (`package_id`,`os`,`retired`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_packages` (
  `package_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `publisher` varchar(100) NOT NULL DEFAULT '',
  `description` varchar(300) NOT NULL DEFAULT '',
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `two_person` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`package_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_assignments` (
  `assignment_id` int(11) NOT NULL AUTO_INCREMENT,
  `policy_id` int(11) NOT NULL,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `priority` int(11) NOT NULL DEFAULT 100,
  `enforce` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uniq_policy_scope` (`policy_id`,`scope_type`,`scope_id`),
  KEY `idx_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_available`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_available` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `update_id` varchar(120) NOT NULL,
  `kb` varchar(24) NOT NULL DEFAULT '',
  `title` varchar(300) NOT NULL DEFAULT '',
  `kind` varchar(12) NOT NULL DEFAULT 'other',
  `severity` varchar(12) NOT NULL DEFAULT 'unspecified',
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `reboot_required` tinyint(1) NOT NULL DEFAULT 0,
  `released_at` datetime DEFAULT NULL,
  `eula_accepted` tinyint(1) NOT NULL DEFAULT 1,
  `version` varchar(80) NOT NULL DEFAULT '',
  `current_version` varchar(80) NOT NULL DEFAULT '',
  `status` varchar(12) NOT NULL DEFAULT 'available',
  `status_source` varchar(40) NOT NULL DEFAULT 'scan',
  `status_by` int(11) DEFAULT NULL,
  `status_at` datetime DEFAULT NULL,
  `approval_id` int(11) DEFAULT NULL,
  `decline_reason` varchar(200) NOT NULL DEFAULT '',
  `first_seen_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `fail_count` int(11) NOT NULL DEFAULT 0,
  `last_attempt_at` datetime DEFAULT NULL,
  `last_job_id` char(36) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_device_update` (`device_id`,`update_id`),
  KEY `idx_device_status` (`device_id`,`status`),
  KEY `idx_client_kind` (`client_id`,`status`,`kind`,`first_seen_at`),
  KEY `idx_update` (`update_id`,`status`),
  KEY `idx_status_seen` (`status`,`first_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_history` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `update_id` varchar(120) NOT NULL,
  `title` varchar(300) NOT NULL DEFAULT '',
  `action` varchar(12) NOT NULL,
  `result` varchar(16) NOT NULL,
  `code` varchar(40) NOT NULL DEFAULT '',
  `detail` varchar(200) NOT NULL DEFAULT '',
  `at` datetime NOT NULL,
  `job_id` char(36) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_device_at` (`device_id`,`at`),
  KEY `idx_client_at` (`client_id`,`at`),
  KEY `idx_job` (`job_id`),
  KEY `idx_at` (`at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_jobs` (
  `job_id` char(36) NOT NULL,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `type` varchar(14) NOT NULL,
  `mode` varchar(8) NOT NULL DEFAULT '',
  `ids_json` text DEFAULT NULL,
  `reboot_policy` varchar(20) NOT NULL DEFAULT 'never',
  `source` varchar(16) NOT NULL DEFAULT 'manual',
  `idem_key` char(64) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `applied_at` datetime DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  UNIQUE KEY `uniq_idem` (`idem_key`),
  KEY `idx_device_type` (`device_id`,`type`,`applied_at`),
  KEY `idx_applied` (`applied_at`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_policies` (
  `policy_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(300) NOT NULL DEFAULT '',
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `settings_json` text NOT NULL,
  `reboot_confirmed_by` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`policy_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_rings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_rings` (
  `ring_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `delay_days` int(11) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 100,
  `description` varchar(200) NOT NULL DEFAULT '',
  PRIMARY KEY (`ring_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `ring_id` int(11) DEFAULT NULL,
  `kinds` varchar(100) NOT NULL DEFAULT '',
  `severities` varchar(100) NOT NULL DEFAULT '',
  `after_days` int(11) NOT NULL DEFAULT 0,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`rule_id`),
  KEY `idx_enabled` (`enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_patch_scans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_patch_scans` (
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `scanned_at` datetime DEFAULT NULL,
  `requested_at` datetime DEFAULT NULL,
  `evaluated_at` datetime DEFAULT NULL,
  `manager` varchar(10) NOT NULL DEFAULT '',
  `scan_state` varchar(10) NOT NULL DEFAULT 'never',
  `wu_state` varchar(10) NOT NULL DEFAULT 'n/a',
  `reboot_pending` tinyint(1) NOT NULL DEFAULT 0,
  `last_install_at` datetime DEFAULT NULL,
  `total_count` int(11) NOT NULL DEFAULT 0,
  `critical_count` int(11) NOT NULL DEFAULT 0,
  `security_count` int(11) NOT NULL DEFAULT 0,
  `optional_count` int(11) NOT NULL DEFAULT 0,
  `driver_count` int(11) NOT NULL DEFAULT 0,
  `reboot_required_count` int(11) NOT NULL DEFAULT 0,
  `truncated` tinyint(1) NOT NULL DEFAULT 0,
  `job_id` char(36) DEFAULT NULL,
  `error` varchar(240) NOT NULL DEFAULT '',
  PRIMARY KEY (`device_id`),
  KEY `idx_client_scanned` (`client_id`,`scanned_at`),
  KEY `idx_scanned` (`scanned_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_policies` (
  `policy_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(300) NOT NULL DEFAULT '',
  `kind` varchar(20) NOT NULL DEFAULT 'agent',
  `body_json` mediumtext NOT NULL,
  `version` int(11) NOT NULL DEFAULT 1,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`policy_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_policy_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_policy_assignments` (
  `assignment_id` int(11) NOT NULL AUTO_INCREMENT,
  `policy_id` int(11) NOT NULL,
  `scope_type` varchar(10) NOT NULL,
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `priority` int(11) NOT NULL DEFAULT 100,
  `enforce` tinyint(1) NOT NULL DEFAULT 0,
  `overrides_json` text DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uniq_assignment` (`policy_id`,`scope_type`,`scope_id`),
  KEY `idx_scope` (`scope_type`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_policy_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_policy_versions` (
  `policy_id` int(11) NOT NULL,
  `version` int(11) NOT NULL,
  `body_json` mediumtext NOT NULL,
  `changed_by` int(11) NOT NULL DEFAULT 0,
  `changed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`policy_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_remote_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_remote_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `connection_type` varchar(50) DEFAULT NULL,
  `connection_url` varchar(1000) DEFAULT NULL,
  `source_ip` varchar(100) DEFAULT NULL,
  `user_agent` varchar(300) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_reporting_token_usage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_reporting_token_usage` (
  `token_id` int(11) NOT NULL,
  `hour_start` datetime NOT NULL,
  `requests` int(11) NOT NULL DEFAULT 0,
  `rows_returned` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`token_id`,`hour_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_reporting_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_reporting_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `token_selector` char(12) NOT NULL,
  `token_digest` char(64) NOT NULL,
  `label` varchar(100) NOT NULL,
  `scope_clients` text DEFAULT NULL,
  `scope_views` text DEFAULT NULL,
  `rate_per_min` int(11) NOT NULL DEFAULT 60,
  `expires_at` datetime NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `uniq_selector` (`token_selector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_schedule_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_schedule_runs` (
  `run_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `schedule_id` int(11) NOT NULL,
  `slot_at` datetime NOT NULL,
  `state` varchar(10) NOT NULL DEFAULT 'running',
  `cursor_device_id` int(11) NOT NULL DEFAULT 0,
  `targeted` int(11) NOT NULL DEFAULT 0,
  `jobs_created` int(11) NOT NULL DEFAULT 0,
  `skipped_overlap` int(11) NOT NULL DEFAULT 0,
  `skipped_gate` int(11) NOT NULL DEFAULT 0,
  `skipped_other` int(11) NOT NULL DEFAULT 0,
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`run_id`),
  UNIQUE KEY `uniq_slot` (`schedule_id`,`slot_at`),
  KEY `idx_state` (`state`),
  KEY `idx_started` (`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_schedules` (
  `schedule_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `script_id` int(11) NOT NULL,
  `script_version` int(11) NOT NULL,
  `body_sha256` char(64) NOT NULL,
  `params_json` text DEFAULT NULL,
  `target_type` varchar(10) NOT NULL,
  `target_id` int(11) NOT NULL DEFAULT 0,
  `kind` varchar(10) NOT NULL,
  `interval_s` int(11) DEFAULT NULL,
  `cron_expr` varchar(100) NOT NULL DEFAULT '',
  `jitter_s` int(11) NOT NULL DEFAULT 0,
  `overlap` varchar(6) NOT NULL DEFAULT 'skip',
  `expires_s` int(11) NOT NULL DEFAULT 3600,
  `timeout_s` int(11) NOT NULL DEFAULT 300,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `approval_id` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `next_run_at` datetime DEFAULT NULL,
  `last_run_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `execution_context` varchar(16) NOT NULL DEFAULT 'system',
  `user_session` varchar(64) DEFAULT NULL,
  `include_other_rmm` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`schedule_id`),
  UNIQUE KEY `uniq_name` (`name`),
  KEY `idx_due` (`enabled`,`next_run_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_script_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_script_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `script_id` int(11) DEFAULT NULL,
  `asset_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `status` varchar(20) DEFAULT 'pending',
  `tactical_job_id` varchar(200) DEFAULT NULL,
  `output` longtext DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `started_at` datetime DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_script_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_script_versions` (
  `script_id` int(11) NOT NULL,
  `version` int(11) NOT NULL,
  `body` mediumtext NOT NULL,
  `body_sha256` char(64) NOT NULL,
  `params_schema_json` text DEFAULT NULL,
  `signature` varchar(100) NOT NULL DEFAULT '',
  `signing_key_id` varchar(32) NOT NULL DEFAULT '',
  `note` varchar(200) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `execution_context` varchar(16) NOT NULL DEFAULT 'system',
  PRIMARY KEY (`script_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_scripts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_scripts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `script_type` varchar(20) DEFAULT 'powershell',
  `script_body` longtext DEFAULT NULL,
  `tactical_script_id` int(11) DEFAULT NULL,
  `rmm_integration_id` int(11) NOT NULL DEFAULT 0,
  `enabled` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_integration_script` (`rmm_integration_id`,`tactical_script_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_scripts_v2`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_scripts_v2` (
  `script_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` varchar(500) NOT NULL DEFAULT '',
  `language` varchar(12) NOT NULL,
  `platform` varchar(10) NOT NULL,
  `tags_json` text DEFAULT NULL,
  `owner_id` int(11) NOT NULL DEFAULT 0,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `destructive` tinyint(1) NOT NULL DEFAULT 0,
  `timeout_s` int(11) NOT NULL DEFAULT 300,
  `current_version` int(11) NOT NULL DEFAULT 0,
  `retired_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`script_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_software_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_software_history` (
  `history_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `software_key` char(40) NOT NULL,
  `name` varchar(200) NOT NULL,
  `source` varchar(12) NOT NULL,
  `change_type` varchar(12) NOT NULL,
  `old_version` varchar(100) DEFAULT NULL,
  `new_version` varchar(100) DEFAULT NULL,
  `publisher` varchar(200) NOT NULL DEFAULT '',
  `occurred_at` datetime NOT NULL,
  PRIMARY KEY (`history_id`),
  KEY `idx_device_time` (`device_id`,`occurred_at`),
  KEY `idx_device_key` (`device_id`,`software_key`),
  KEY `idx_time` (`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_software_hosts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_software_hosts` (
  `host` varchar(253) NOT NULL,
  `note` varchar(120) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`host`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_storage_scan_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_storage_scan_state` (
  `device_id` int(11) NOT NULL,
  `last_requested_at` datetime NOT NULL,
  `last_job_id` char(36) DEFAULT NULL,
  `last_source` varchar(12) NOT NULL DEFAULT 'manual',
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_storage_scans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_storage_scans` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `job_id` char(36) NOT NULL,
  `scanned_at` datetime NOT NULL,
  `complete` tinyint(4) NOT NULL DEFAULT 1,
  `truncated` tinyint(4) NOT NULL DEFAULT 0,
  `volume_count` int(11) NOT NULL DEFAULT 0,
  `result_json` mediumtext NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_storage_scan_job` (`job_id`),
  KEY `idx_storage_scan_device` (`device_id`,`scanned_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_storage_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_storage_state` (
  `name` varchar(64) NOT NULL,
  `watermark` datetime DEFAULT NULL,
  `detail` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_daily_budget`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_daily_budget` (
  `scope` varchar(24) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `day` date NOT NULL,
  `used_count` int(11) NOT NULL DEFAULT 0,
  `used_bytes` bigint(20) NOT NULL DEFAULT 0,
  `flagged` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`scope`,`subject_id`,`day`),
  KEY `idx_day` (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_metric_rollup_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_metric_rollup_state` (
  `name` varchar(64) NOT NULL,
  `watermark` datetime DEFAULT NULL,
  `detail` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_pending_client_moves`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_pending_client_moves` (
  `device_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_hot_store_faults`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_hot_store_faults` (
  `store` varchar(32) NOT NULL,
  `dropped` bigint(20) NOT NULL DEFAULT 0,
  `errors` bigint(20) NOT NULL DEFAULT 0,
  `first_at` datetime NOT NULL,
  `last_at` datetime NOT NULL,
  `last_error` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`store`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_data_store_connection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_data_store_connection` (
  `id` tinyint(4) NOT NULL,
  `host` varchar(255) NOT NULL DEFAULT '127.0.0.1',
  `port` int(11) NOT NULL DEFAULT 5432,
  `db_name` varchar(63) NOT NULL DEFAULT '',
  `db_user` varchar(63) NOT NULL DEFAULT '',
  `password_sealed` text DEFAULT NULL,
  `sslmode` varchar(16) NOT NULL DEFAULT 'prefer',
  `sslrootcert` varchar(255) DEFAULT NULL,
  `schema_name` varchar(63) NOT NULL DEFAULT 'public',
  `storage_mode` varchar(16) DEFAULT NULL,
  `server_version` varchar(64) DEFAULT NULL,
  `tested_at` datetime DEFAULT NULL,
  `test_ok` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_store_migration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_store_migration` (
  `run_id` int(11) NOT NULL AUTO_INCREMENT,
  `from_store` varchar(16) NOT NULL,
  `to_store` varchar(16) NOT NULL,
  `mode` varchar(8) NOT NULL DEFAULT 'full',
  `state` varchar(24) NOT NULL,
  `dual_write` tinyint(1) NOT NULL DEFAULT 0,
  `dual_faults` int(11) NOT NULL DEFAULT 0,
  `started_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `cutover_at` datetime DEFAULT NULL,
  `rollback_until` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `purged_at` datetime DEFAULT NULL,
  `actor` varchar(100) NOT NULL DEFAULT '',
  `params` text DEFAULT NULL,
  `checkpoints` mediumtext DEFAULT NULL,
  `summary` mediumtext DEFAULT NULL,
  `last_error` varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`run_id`),
  KEY `idx_state` (`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_pg_credential_rotations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_pg_credential_rotations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rotated_at` datetime NOT NULL,
  `rotated_by` varchar(100) NOT NULL DEFAULT '',
  `note` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_rotated_at` (`rotated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_storm_summaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_storm_summaries` (
  `scope` varchar(30) NOT NULL,
  `bucket` datetime NOT NULL,
  `alert_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`scope`,`bucket`),
  KEY `idx_open` (`resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_sync_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_sync_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `integration_id` int(11) NOT NULL,
  `started_at` datetime DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  `status` varchar(20) DEFAULT 'running',
  `assets_created` int(11) DEFAULT 0,
  `assets_updated` int(11) DEFAULT 0,
  `assets_matched` int(11) DEFAULT 0,
  `assets_skipped` int(11) DEFAULT 0,
  `errors` text DEFAULT NULL,
  `triggered_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_tags` (
  `tag_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `color` varchar(7) NOT NULL DEFAULT '',
  `description` varchar(200) NOT NULL DEFAULT '',
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`tag_id`),
  UNIQUE KEY `uniq_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_token_buckets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_token_buckets` (
  `bucket_key` varchar(80) NOT NULL,
  `tokens` double NOT NULL DEFAULT 0,
  `refilled_ms` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`bucket_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_version_hosted`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_version_hosted` (
  `version_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`version_id`),
  KEY `idx_file` (`file_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_advisory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_advisory` (
  `advisory_id` varchar(64) NOT NULL,
  `source` varchar(12) NOT NULL DEFAULT 'osv',
  `summary` varchar(500) NOT NULL DEFAULT '',
  `severity` varchar(10) NOT NULL DEFAULT 'unknown',
  `cvss` decimal(3,1) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `modified_at` datetime DEFAULT NULL,
  `withdrawn_at` datetime DEFAULT NULL,
  `exploited` tinyint(4) NOT NULL DEFAULT 0,
  `loaded_at` datetime NOT NULL,
  PRIMARY KEY (`advisory_id`),
  KEY `idx_vuln_adv_exploited` (`exploited`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_affected`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_affected` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `advisory_id` varchar(64) NOT NULL,
  `ecosystem` varchar(64) NOT NULL,
  `package_name` varchar(200) NOT NULL,
  `scheme` varchar(10) NOT NULL,
  `ranges_json` mediumtext NOT NULL,
  `fixed_version` varchar(100) DEFAULT NULL,
  `no_fix` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_vuln_aff_pkg` (`ecosystem`,`package_name`),
  KEY `idx_vuln_aff_adv` (`advisory_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_alias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_alias` (
  `alias_id` varchar(64) NOT NULL,
  `name_pattern` varchar(200) NOT NULL,
  `publisher_pattern` varchar(200) NOT NULL DEFAULT '',
  `package` varchar(200) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`alias_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_cve`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_cve` (
  `advisory_id` varchar(64) NOT NULL,
  `cve_id` varchar(32) NOT NULL,
  PRIMARY KEY (`advisory_id`,`cve_id`),
  KEY `idx_vuln_cve` (`cve_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_device_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_device_state` (
  `device_id` int(11) NOT NULL,
  `last_scanned_at` datetime NOT NULL,
  `fingerprint` char(40) NOT NULL,
  `open_critical` int(11) NOT NULL DEFAULT 0,
  `open_high` int(11) NOT NULL DEFAULT 0,
  `open_medium` int(11) NOT NULL DEFAULT 0,
  `open_low` int(11) NOT NULL DEFAULT 0,
  `open_unknown` int(11) NOT NULL DEFAULT 0,
  `exploited_open` int(11) NOT NULL DEFAULT 0,
  `covered` int(11) NOT NULL DEFAULT 0,
  `uncovered` int(11) NOT NULL DEFAULT 0,
  `truncated` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_feed_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_feed_state` (
  `source` varchar(12) NOT NULL,
  `scope` varchar(80) NOT NULL,
  `etag` varchar(200) DEFAULT NULL,
  `cursor_json` text DEFAULT NULL,
  `last_success_at` datetime DEFAULT NULL,
  `last_attempt_at` datetime DEFAULT NULL,
  `last_error` varchar(300) DEFAULT NULL,
  `advisory_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`source`,`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_finding`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_finding` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `device_id` int(11) NOT NULL,
  `software_key` char(40) NOT NULL,
  `advisory_id` varchar(64) NOT NULL,
  `software_name` varchar(200) NOT NULL DEFAULT '',
  `installed_version` varchar(100) NOT NULL DEFAULT '',
  `fixed_version` varchar(100) DEFAULT NULL,
  `severity` varchar(10) NOT NULL DEFAULT 'unknown',
  `confidence` varchar(8) NOT NULL DEFAULT 'high',
  `exploited` tinyint(4) NOT NULL DEFAULT 0,
  `status` varchar(10) NOT NULL DEFAULT 'open',
  `mute_rule_id` int(11) DEFAULT NULL,
  `first_seen_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `fixed_at` datetime DEFAULT NULL,
  `reopened` smallint(6) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vuln_finding` (`device_id`,`software_key`,`advisory_id`),
  KEY `idx_vuln_finding_dev` (`device_id`,`status`),
  KEY `idx_vuln_finding_adv` (`advisory_id`,`status`),
  KEY `idx_vuln_finding_status` (`status`,`severity`),
  KEY `idx_vuln_finding_fixed` (`fixed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_kev`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_kev` (
  `cve_id` varchar(32) NOT NULL,
  `added_at` date DEFAULT NULL,
  `due_at` date DEFAULT NULL,
  `ransomware` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`cve_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rmm_vuln_mute`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rmm_vuln_mute` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `scope` varchar(8) NOT NULL DEFAULT 'global',
  `scope_id` int(11) NOT NULL DEFAULT 0,
  `advisory_id` varchar(64) DEFAULT NULL,
  `software_name` varchar(200) DEFAULT NULL,
  `kind` varchar(16) NOT NULL DEFAULT 'false_positive',
  `reason` varchar(500) NOT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vuln_mute_scope` (`scope`,`scope_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- RivetCore migration 0047_reporting_views (1.0.0-rc.45): 17 read-only `rpt_*` views for Power BI / any BI
-- tool. No table, column or row is touched; CREATE OR REPLACE VIEW is idempotent. Mirrored here exactly as
-- MigrationRunner produced them (SHOW CREATE TABLE/mysqldump against a migrated scratch database), with the
-- DEFINER clause stripped per vendor/rivet/rivet-core/UPGRADING.md "Adopting the reporting views" point 1, so
-- a fresh install and an upgraded one own the views as whichever account runs db.sql / the migration, not a
-- hardcoded one. See RivetCore\Reporting\ReportingCatalog for the grain/columns/meaning of each view.
--

DROP VIEW IF EXISTS `rpt_alerts`;
DROP VIEW IF EXISTS `rpt_audit_events`;
DROP VIEW IF EXISTS `rpt_change_events`;
DROP VIEW IF EXISTS `rpt_check_results`;
DROP VIEW IF EXISTS `rpt_check_status`;
DROP VIEW IF EXISTS `rpt_device_groups`;
DROP VIEW IF EXISTS `rpt_device_health_daily`;
DROP VIEW IF EXISTS `rpt_device_health_hourly`;
DROP VIEW IF EXISTS `rpt_device_tags`;
DROP VIEW IF EXISTS `rpt_devices`;
DROP VIEW IF EXISTS `rpt_hypervisor_hosts`;
DROP VIEW IF EXISTS `rpt_hypervisor_vms`;
DROP VIEW IF EXISTS `rpt_patch_compliance`;
DROP VIEW IF EXISTS `rpt_patch_history`;
DROP VIEW IF EXISTS `rpt_patch_updates`;
DROP VIEW IF EXISTS `rpt_software_changes`;
DROP VIEW IF EXISTS `rpt_software_inventory`;
CREATE VIEW `rpt_alerts` AS select `a`.`meta_id` AS `alert_row_id`,`a`.`alert_id` AS `alert_id`,`a`.`device_id` AS `device_id`,`a`.`client_id` AS `client_id`,`a`.`check_key` AS `check_name`,`a`.`episode` AS `episode`,`a`.`severity` AS `severity`,`a`.`state` AS `state`,cast(case when `a`.`state` = 'resolved' then 0 else 1 end as signed) AS `is_open`,`a`.`opened_at` AS `opened_at`,`a`.`acked_at` AS `acked_at`,`a`.`resolved_at` AS `resolved_at`,`a`.`resolve_reason` AS `resolve_reason`,cast(timestampdiff(SECOND,`a`.`opened_at`,coalesce(`a`.`resolved_at`,utc_timestamp())) as signed) AS `duration_s`,cast(timestampdiff(SECOND,`a`.`opened_at`,`a`.`acked_at`) as signed) AS `time_to_ack_s` from `rmm_alert_meta` `a`;
CREATE VIEW `rpt_audit_events` AS select `a`.`audit_id` AS `audit_id`,`a`.`event_type` AS `event_type`,`a`.`action` AS `action`,`a`.`entity_type` AS `entity_type`,`a`.`actor_user_id` AS `actor_user_id`,`a`.`created_at` AS `created_at` from `audit_events` `a`;
CREATE VIEW `rpt_change_events` AS select `e`.`change_id` AS `change_id`,`e`.`device_id` AS `device_id`,coalesce(`e`.`client_id`,`d`.`client_id`) AS `client_id`,`e`.`occurred_at` AS `occurred_at`,`e`.`received_at` AS `received_at`,`e`.`kind` AS `kind`,`e`.`watch` AS `watch`,`e`.`change_type` AS `change_type`,case `e`.`change_type` when 1 then 'added' when 3 then 'removed' else 'modified' end AS `change_name`,`e`.`flags` AS `flags` from (`endpoint_agent_change_records` `e` left join `endpoint_agent_devices` `d` on(`d`.`device_id` = `e`.`device_id`));
CREATE VIEW `rpt_check_results` AS select `h`.`hist_id` AS `result_id`,`h`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`h`.`check_key` AS `check_name`,`h`.`status` AS `status`,`h`.`reported_at` AS `reported_at` from (`endpoint_agent_check_history` `h` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `h`.`device_id`)) where `h`.`reported_at` >= utc_timestamp() - interval 31 day;
CREATE VIEW `rpt_check_status` AS select `c`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`c`.`check_key` AS `check_name`,`c`.`status` AS `status`,`e`.`tier` AS `tier`,`e`.`flapping` AS `flapping`,`c`.`consecutive_failures` AS `consecutive_failures`,`c`.`consecutive_ok` AS `consecutive_ok`,`c`.`episode` AS `episode`,`c`.`last_reported_at` AS `last_reported_at`,`c`.`last_changed_at` AS `last_changed_at` from ((`endpoint_agent_checks` `c` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `c`.`device_id`)) left join `rmm_check_eval` `e` on(`e`.`device_id` = `c`.`device_id` and `e`.`check_key` = `c`.`check_key`));
CREATE VIEW `rpt_device_groups` AS select `d`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`g`.`group_id` AS `group_id`,`g`.`name` AS `group_name` from ((`rmm_group_devices` `gd` join `rmm_groups` `g` on(`g`.`group_id` = `gd`.`group_id`)) join `endpoint_agent_devices` `d` on(`d`.`device_id` = `gd`.`device_id`));
CREATE VIEW `rpt_device_health_daily` AS select `dv`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`m`.`asset_id` AS `asset_id`,`m`.`metric_key` AS `metric_name`,`m`.`instance` AS `instance`,`m`.`day_start` AS `day_start`,cast(`m`.`samples` as signed) AS `samples`,`m`.`sum_value` AS `sum_value`,`m`.`min_value` AS `min_value`,`m`.`max_value` AS `max_value`,`m`.`sum_value` / nullif(`m`.`samples`,0) AS `avg_value` from ((`rmm_metric_daily` `m` join (select `endpoint_agent_devices`.`asset_id` AS `asset_id`,max(`endpoint_agent_devices`.`device_id`) AS `device_id` from `endpoint_agent_devices` where `endpoint_agent_devices`.`asset_id` is not null and `endpoint_agent_devices`.`asset_id` > 0 group by `endpoint_agent_devices`.`asset_id`) `dv` on(`dv`.`asset_id` = `m`.`asset_id`)) join `endpoint_agent_devices` `d` on(`d`.`device_id` = `dv`.`device_id`));
CREATE VIEW `rpt_device_health_hourly` AS select `dv`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`m`.`asset_id` AS `asset_id`,`m`.`metric_key` AS `metric_name`,`m`.`instance` AS `instance`,`m`.`hour_start` AS `hour_start`,cast(`m`.`samples` as signed) AS `samples`,`m`.`sum_value` AS `sum_value`,`m`.`min_value` AS `min_value`,`m`.`max_value` AS `max_value`,`m`.`sum_value` / nullif(`m`.`samples`,0) AS `avg_value` from ((`rmm_metric_hourly` `m` join (select `endpoint_agent_devices`.`asset_id` AS `asset_id`,max(`endpoint_agent_devices`.`device_id`) AS `device_id` from `endpoint_agent_devices` where `endpoint_agent_devices`.`asset_id` is not null and `endpoint_agent_devices`.`asset_id` > 0 group by `endpoint_agent_devices`.`asset_id`) `dv` on(`dv`.`asset_id` = `m`.`asset_id`)) join `endpoint_agent_devices` `d` on(`d`.`device_id` = `dv`.`device_id`));
CREATE VIEW `rpt_device_tags` AS select `d`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`t`.`tag_id` AS `tag_id`,`t`.`name` AS `tag_name`,`dt`.`source` AS `tag_source` from ((`rmm_device_tags` `dt` join `rmm_tags` `t` on(`t`.`tag_id` = `dt`.`tag_id`)) join `endpoint_agent_devices` `d` on(`d`.`device_id` = `dt`.`device_id`));
CREATE VIEW `rpt_devices` AS select `d`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`d`.`location_id` AS `site_id`,`d`.`asset_id` AS `asset_id`,`d`.`hostname` AS `hostname`,`d`.`os` AS `os`,`d`.`os_version` AS `os_version`,`d`.`arch` AS `arch`,`d`.`manufacturer` AS `manufacturer`,`d`.`model` AS `model`,`d`.`agent_version` AS `agent_version`,`d`.`ring` AS `ring`,`d`.`link_state` AS `link_state`,case when `d`.`retired_at` is not null then 'retired' when `d`.`revoked_at` is not null then 'revoked' when `d`.`last_checkin_at` is null then 'never' when `d`.`last_checkin_at` >= utc_timestamp() - interval coalesce(`st`.`offline_after_s`,900) second then 'online' when `d`.`last_checkin_at` >= utc_timestamp() - interval coalesce(`st`.`stale_after_s`,604800) second then 'offline' else 'stale' end AS `status`,`d`.`first_seen_at` AS `first_seen_at`,`d`.`last_checkin_at` AS `last_checkin_at`,`d`.`last_inventory_at` AS `last_inventory_at`,`d`.`retired_at` AS `retired_at`,`d`.`revoked_at` AS `revoked_at`,`d`.`uptime_s` AS `uptime_s`,`d`.`pending_reboot` AS `pending_reboot`,cast(case when `hh`.`device_id` is null then 0 else 1 end as signed) AS `is_hypervisor_host`,`ps`.`scan_state` AS `patch_scan_state`,`ps`.`scanned_at` AS `patch_scanned_at`,`ps`.`total_count` AS `patch_pending_count`,`ps`.`critical_count` AS `patch_critical_count`,`ps`.`security_count` AS `patch_security_count`,`ps`.`reboot_pending` AS `patch_reboot_pending` from (((`endpoint_agent_devices` `d` left join `endpoint_agent_settings` `st` on(`st`.`id` = 1)) left join `rmm_hypervisor_hosts` `hh` on(`hh`.`device_id` = `d`.`device_id`)) left join `rmm_patch_scans` `ps` on(`ps`.`device_id` = `d`.`device_id`));
CREATE VIEW `rpt_hypervisor_hosts` AS select `h`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`h`.`platform` AS `platform`,`h`.`version` AS `version`,`h`.`cluster_name` AS `cluster_name`,`h`.`quorate` AS `quorate`,`h`.`failed_groups` AS `failed_groups`,`h`.`vm_count` AS `vm_count`,`h`.`truncated` AS `is_truncated`,`h`.`last_collected_at` AS `last_collected_at`,`h`.`last_report_at` AS `last_report_at`,`h`.`ignored` AS `ignored` from (`rmm_hypervisor_hosts` `h` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `h`.`device_id`));
CREATE VIEW `rpt_hypervisor_vms` AS select `v`.`vm_id` AS `vm_id`,`v`.`device_id` AS `host_device_id`,`d`.`client_id` AS `client_id`,`v`.`name` AS `vm_name`,`v`.`type` AS `vm_type`,`v`.`state` AS `state`,`v`.`state_changed_at` AS `state_changed_at`,`v`.`node` AS `node`,`v`.`cpus` AS `cpus`,`v`.`cpu_pct` AS `cpu_pct`,`v`.`mem_bytes` AS `mem_bytes`,`v`.`mem_max_bytes` AS `mem_max_bytes`,`v`.`disk_bytes` AS `disk_bytes`,`v`.`disk_used_bytes` AS `disk_used_bytes`,`v`.`uptime_s` AS `uptime_s`,`v`.`template` AS `is_template`,`v`.`snapshot_count` AS `snapshot_count`,`v`.`oldest_snapshot_at` AS `oldest_snapshot_at`,`v`.`last_backup_at` AS `last_backup_at`,`v`.`last_backup_result` AS `last_backup_result`,`v`.`backup_covered` AS `backup_covered`,`v`.`guest_agent` AS `guest_agent`,`v`.`replication` AS `replication`,`v`.`ignored` AS `ignored`,`v`.`first_seen_at` AS `first_seen_at`,`v`.`last_seen_at` AS `last_seen_at`,`v`.`missing_since` AS `missing_since` from (`rmm_hypervisor_vms` `v` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `v`.`device_id`));
CREATE VIEW `rpt_patch_compliance` AS select `ps`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`ps`.`scan_state` AS `scan_state`,`ps`.`wu_state` AS `wu_state`,`ps`.`manager` AS `manager`,`ps`.`scanned_at` AS `scanned_at`,`ps`.`last_install_at` AS `last_install_at`,`ps`.`reboot_pending` AS `reboot_pending`,`ps`.`total_count` AS `pending_total`,`ps`.`critical_count` AS `pending_critical`,`ps`.`security_count` AS `pending_security`,`ps`.`optional_count` AS `pending_optional`,`ps`.`driver_count` AS `pending_driver`,`ps`.`reboot_required_count` AS `reboot_required_count`,cast(coalesce(`av`.`important_n`,0) as signed) AS `missing_important_count`,`av`.`oldest_important_at` AS `oldest_missing_important_at`,cast(coalesce(`av`.`failed_n`,0) as signed) AS `failed_update_count`,`ck`.`status` AS `compliance_status` from (((`rmm_patch_scans` `ps` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `ps`.`device_id`)) left join (select `rmm_patch_available`.`device_id` AS `device_id`,sum(case when `rmm_patch_available`.`kind` in ('critical','security') and `rmm_patch_available`.`status` in ('available','approved','failed') then 1 else 0 end) AS `important_n`,min(case when `rmm_patch_available`.`kind` in ('critical','security') and `rmm_patch_available`.`status` in ('available','approved','failed') then `rmm_patch_available`.`first_seen_at` end) AS `oldest_important_at`,sum(case when `rmm_patch_available`.`status` = 'failed' then 1 else 0 end) AS `failed_n` from `rmm_patch_available` group by `rmm_patch_available`.`device_id`) `av` on(`av`.`device_id` = `ps`.`device_id`)) left join `endpoint_agent_checks` `ck` on(`ck`.`device_id` = `ps`.`device_id` and `ck`.`check_key` = 'patch.compliance'));
CREATE VIEW `rpt_patch_history` AS select `h`.`id` AS `patch_history_id`,`h`.`device_id` AS `device_id`,`h`.`client_id` AS `client_id`,`h`.`update_id` AS `update_id`,`h`.`title` AS `title`,`h`.`action` AS `action`,`h`.`result` AS `result`,`h`.`code` AS `code`,`h`.`at` AS `occurred_at` from `rmm_patch_history` `h`;
CREATE VIEW `rpt_patch_updates` AS select `p`.`id` AS `patch_row_id`,`p`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`p`.`update_id` AS `update_id`,`p`.`kb` AS `kb`,`p`.`title` AS `title`,`p`.`kind` AS `kind`,`p`.`severity` AS `severity`,`p`.`status` AS `status`,`p`.`reboot_required` AS `reboot_required`,`p`.`size_bytes` AS `size_bytes`,`p`.`released_at` AS `released_at`,`p`.`first_seen_at` AS `first_seen_at`,`p`.`last_seen_at` AS `last_seen_at`,`p`.`status_at` AS `status_at`,`p`.`fail_count` AS `fail_count` from (`rmm_patch_available` `p` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `p`.`device_id`));
CREATE VIEW `rpt_software_changes` AS select `h`.`history_id` AS `software_change_id`,`h`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`h`.`name` AS `software_name`,`h`.`source` AS `source`,`h`.`change_type` AS `change_type`,`h`.`old_version` AS `old_version`,`h`.`new_version` AS `new_version`,`h`.`publisher` AS `publisher`,`h`.`occurred_at` AS `occurred_at` from (`rmm_software_history` `h` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `h`.`device_id`));
CREATE VIEW `rpt_software_inventory` AS select `s`.`device_id` AS `device_id`,`d`.`client_id` AS `client_id`,`s`.`name` AS `software_name`,`s`.`source` AS `source`,`s`.`version` AS `version`,`s`.`publisher` AS `publisher`,`s`.`installed_on` AS `installed_on`,`s`.`first_seen_at` AS `first_seen_at`,`s`.`last_seen_at` AS `last_seen_at` from (`rmm_device_software` `s` join `endpoint_agent_devices` `d` on(`d`.`device_id` = `s`.`device_id`)) where `s`.`removed_at` is null;

DROP TABLE IF EXISTS `security_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` varchar(255) NOT NULL DEFAULT '',
  `setting_updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_assets` (
  `service_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `service_assets_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_assets_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_certificates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_certificates` (
  `service_id` int(11) NOT NULL,
  `certificate_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `certificate_id` (`certificate_id`),
  CONSTRAINT `service_certificates_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_certificates_ibfk_2` FOREIGN KEY (`certificate_id`) REFERENCES `certificates` (`certificate_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_contacts` (
  `service_id` int(11) NOT NULL,
  `contact_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `contact_id` (`contact_id`),
  CONSTRAINT `service_contacts_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_contacts_ibfk_2` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_credentials` (
  `service_id` int(11) NOT NULL,
  `credential_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `credential_id` (`credential_id`),
  CONSTRAINT `service_credentials_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_credentials_ibfk_2` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_documents` (
  `service_id` int(11) NOT NULL,
  `document_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `service_documents_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_documents_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_domains`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_domains` (
  `service_id` int(11) NOT NULL,
  `domain_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `domain_id` (`domain_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_vendors` (
  `service_id` int(11) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  KEY `service_id` (`service_id`),
  KEY `vendor_id` (`vendor_id`),
  CONSTRAINT `service_vendors_ibfk_1` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`) ON DELETE CASCADE,
  CONSTRAINT `service_vendors_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`vendor_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `services` (
  `service_id` int(11) NOT NULL AUTO_INCREMENT,
  `service_name` varchar(200) NOT NULL,
  `service_description` varchar(200) NOT NULL,
  `service_category` varchar(20) NOT NULL,
  `service_importance` varchar(10) NOT NULL,
  `service_backup` varchar(200) DEFAULT NULL,
  `service_notes` mediumtext NOT NULL,
  `service_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `service_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `service_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `service_accessed_at` datetime DEFAULT NULL,
  `service_review_due` date DEFAULT NULL,
  `service_client_id` int(11) NOT NULL,
  PRIMARY KEY (`service_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_catalog_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_catalog_items` (
  `catalog_item_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `ticket_subject_template` varchar(500) DEFAULT NULL,
  `ticket_category_id` int(11) DEFAULT NULL,
  `default_priority` varchar(200) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`catalog_item_id`),
  KEY `ticket_category_id` (`ticket_category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `company_id` int(11) NOT NULL,
  `config_current_database_version` varchar(10) NOT NULL,
  `config_start_page` varchar(200) DEFAULT 'clients.php',
  `config_smtp_provider` varchar(200) DEFAULT NULL,
  `config_smtp_host` varchar(200) DEFAULT NULL,
  `config_smtp_port` int(5) DEFAULT NULL,
  `config_smtp_encryption` varchar(200) DEFAULT NULL,
  `config_smtp_username` varchar(200) DEFAULT NULL,
  `config_smtp_password` text DEFAULT NULL,
  `config_mail_from_email` varchar(200) DEFAULT NULL,
  `config_mail_from_name` varchar(200) DEFAULT NULL,
  `config_imap_provider` varchar(200) DEFAULT NULL,
  `config_mail_oauth_client_id` varchar(255) DEFAULT NULL,
  `config_mail_oauth_client_secret` text DEFAULT NULL,
  `config_mail_oauth_tenant_id` varchar(255) DEFAULT NULL,
  `config_mail_oauth_refresh_token` text DEFAULT NULL,
  `config_mail_oauth_access_token` text DEFAULT NULL,
  `config_mail_oauth_access_token_expires_at` datetime DEFAULT NULL,
  `config_imap_host` varchar(200) DEFAULT NULL,
  `config_imap_port` int(5) DEFAULT NULL,
  `config_imap_encryption` varchar(200) DEFAULT NULL,
  `config_imap_username` varchar(200) DEFAULT NULL,
  `config_imap_password` text DEFAULT NULL,
  `config_default_transfer_from_account` int(11) DEFAULT NULL,
  `config_default_transfer_to_account` int(11) DEFAULT NULL,
  `config_default_payment_account` int(11) DEFAULT NULL,
  `config_default_expense_account` int(11) DEFAULT NULL,
  `config_default_payment_method` varchar(200) DEFAULT NULL,
  `config_default_expense_payment_method` varchar(200) DEFAULT NULL,
  `config_default_calendar` int(11) DEFAULT NULL,
  `config_default_net_terms` int(11) DEFAULT NULL,
  `config_default_hourly_rate` decimal(15,2) NOT NULL DEFAULT 0.00,
  `config_project_prefix` varchar(200) NOT NULL DEFAULT 'PRJ-',
  `config_project_next_number` int(11) NOT NULL DEFAULT 1,
  `config_invoice_prefix` varchar(200) DEFAULT NULL,
  `config_invoice_next_number` int(11) DEFAULT NULL,
  `config_invoice_footer` text DEFAULT NULL,
  `config_invoice_from_name` varchar(200) DEFAULT NULL,
  `config_invoice_from_email` varchar(200) DEFAULT NULL,
  `config_invoice_late_fee_enable` tinyint(1) NOT NULL DEFAULT 0,
  `config_invoice_late_fee_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `config_invoice_paid_notification_email` varchar(200) DEFAULT NULL,
  `config_invoice_show_tax_id` tinyint(1) NOT NULL DEFAULT 0,
  `config_recurring_invoice_prefix` varchar(200) DEFAULT NULL,
  `config_recurring_invoice_next_number` int(11) NOT NULL DEFAULT 1,
  `config_quote_prefix` varchar(200) DEFAULT NULL,
  `config_quote_next_number` int(11) DEFAULT NULL,
  `config_quote_footer` text DEFAULT NULL,
  `config_quote_from_name` varchar(200) DEFAULT NULL,
  `config_quote_from_email` varchar(200) DEFAULT NULL,
  `config_quote_notification_email` varchar(200) DEFAULT NULL,
  `config_ticket_prefix` varchar(200) DEFAULT NULL,
  `config_ticket_next_number` int(11) DEFAULT NULL,
  `config_ticket_from_name` varchar(200) DEFAULT NULL,
  `config_ticket_from_email` varchar(200) DEFAULT NULL,
  `config_ticket_email_parse` tinyint(1) NOT NULL DEFAULT 0,
  `config_ticket_email_parse_unknown_senders` int(1) NOT NULL DEFAULT 0,
  `config_ticket_client_general_notifications` tinyint(1) NOT NULL DEFAULT 1,
  `config_ticket_autoclose_hours` int(5) NOT NULL DEFAULT 72,
  `config_ticket_csat_enable` tinyint(1) NOT NULL DEFAULT 1,
  `config_ticket_csat_reminder_days` int(5) NOT NULL DEFAULT 3,
  `config_ticket_csat_low_rating_threshold` tinyint(4) NOT NULL DEFAULT 2,
  `config_ticket_csat_google_review_url` varchar(255) DEFAULT NULL,
  `config_ticket_new_ticket_notification_email` varchar(200) DEFAULT NULL,
  `config_ticket_default_billable` tinyint(1) NOT NULL DEFAULT 0,
  `config_ticket_timer_autostart` tinyint(1) NOT NULL DEFAULT 0,
  `config_enable_cron` tinyint(1) NOT NULL DEFAULT 0,
  `config_recurring_auto_send_invoice` tinyint(1) NOT NULL DEFAULT 1,
  `config_enable_alert_domain_expire` tinyint(1) NOT NULL DEFAULT 1,
  `config_send_invoice_reminders` tinyint(1) NOT NULL DEFAULT 1,
  `config_invoice_overdue_reminders` varchar(200) DEFAULT NULL,
  `config_azure_client_id` varchar(200) DEFAULT NULL,
  `config_azure_client_secret` text DEFAULT NULL,
  `config_oidc_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_oidc_issuer` varchar(255) DEFAULT NULL,
  `config_oidc_client_id` varchar(255) DEFAULT NULL,
  `config_oidc_client_secret` text DEFAULT NULL,
  `config_oidc_link_by_email` tinyint(1) NOT NULL DEFAULT 0,
  `config_oidc_require_verified_email` tinyint(1) NOT NULL DEFAULT 1,
  `config_module_enable_itdoc` tinyint(1) NOT NULL DEFAULT 1,
  `config_module_enable_accounting` tinyint(1) NOT NULL DEFAULT 1,
  `config_module_enable_ticket_charges` tinyint(1) NOT NULL DEFAULT 1,
  `config_client_portal_enable` tinyint(1) NOT NULL DEFAULT 1,
  `config_login_message` text DEFAULT NULL,
  `config_login_key_required` tinyint(1) NOT NULL DEFAULT 0,
  `config_login_key_secret` text DEFAULT NULL,
  `config_login_remember_me_expire` int(11) NOT NULL DEFAULT 3,
  `config_log_retention` int(11) NOT NULL DEFAULT 90,
  `config_login_session_lifetime` int(11) NOT NULL DEFAULT 10080,
  `config_backup_auto_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_backup_frequency` varchar(20) NOT NULL DEFAULT 'daily',
  `config_backup_retain_count` int(11) NOT NULL DEFAULT 7,
  `config_backup_s3_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_backup_s3_endpoint` varchar(255) DEFAULT NULL,
  `config_backup_s3_region` varchar(100) NOT NULL DEFAULT 'us-east-1',
  `config_backup_s3_bucket` varchar(255) DEFAULT NULL,
  `config_backup_s3_access_key` varchar(255) DEFAULT NULL,
  `config_backup_s3_secret_key` text DEFAULT NULL,
  `config_backup_s3_path_style` tinyint(1) NOT NULL DEFAULT 1,
  `config_backup_s3_prefix` varchar(255) DEFAULT NULL,
  `config_backup_passphrase` text DEFAULT NULL,
  `config_backup_allow_unencrypted_override` tinyint(1) NOT NULL DEFAULT 0,
  `config_comet_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_comet_server_url` varchar(500) NOT NULL DEFAULT 'http://10.1.0.35:8060',
  `config_comet_admin_user` varchar(200) NOT NULL DEFAULT '',
  `config_comet_admin_pass` varchar(512) NOT NULL DEFAULT '',
  `config_comet_auto_ticket` tinyint(1) NOT NULL DEFAULT 0,
  `config_comet_verify_ssl` tinyint(1) NOT NULL DEFAULT 1,
  `config_comet_totp_secret` varchar(512) NOT NULL DEFAULT '',
  `config_comet_webhook_secret` varchar(512) NOT NULL DEFAULT '',
  `config_outlook_cal_client_id` varchar(200) DEFAULT NULL,
  `config_outlook_cal_client_secret` text DEFAULT NULL,
  `config_outlook_cal_tenant_id` varchar(200) DEFAULT NULL,
  `config_module_enable_ticketing` tinyint(1) NOT NULL DEFAULT 1,
  `config_theme` varchar(200) DEFAULT 'blue',
  `config_telemetry` tinyint(1) DEFAULT 0,
  `config_timezone` varchar(200) NOT NULL DEFAULT 'America/New_York',
  `config_destructive_deletes_enable` tinyint(1) NOT NULL DEFAULT 0,
  `config_whitelabel_enabled` int(11) NOT NULL DEFAULT 0,
  `config_whitelabel_key` text DEFAULT NULL,
  `config_ticket_default_view` tinyint(1) NOT NULL DEFAULT 0,
  `config_ticket_ordering` tinyint(1) NOT NULL DEFAULT 0,
  `config_ticket_moving_columns` tinyint(1) NOT NULL DEFAULT 1,
  `config_vault_canonical_key` text DEFAULT NULL,
  `config_vault_canonical_key_set_at` datetime DEFAULT NULL,
  `config_push_enabled_types` text DEFAULT NULL,
  `config_module_enable_rmm` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_default_integration_id` int(11) DEFAULT NULL,
  `config_rmm_auto_ticket_severities` varchar(100) NOT NULL DEFAULT '',
  `config_rmm_alert_ticket_category_id` int(11) DEFAULT NULL,
  `config_module_enable_kb` tinyint(1) NOT NULL DEFAULT 0,
  `config_module_enable_live_chat` tinyint(1) NOT NULL DEFAULT 0,
  `config_module_enable_unifi` tinyint(1) NOT NULL DEFAULT 0,
  `config_unifi_default_integration_id` int(11) DEFAULT NULL,
  `config_ai_enable` tinyint(1) NOT NULL DEFAULT 1,
  `config_ai_max_input_chars` int(11) NOT NULL DEFAULT 12000,
  `config_ai_timeout_seconds` int(11) NOT NULL DEFAULT 25,
  `config_theme_accent_custom` varchar(7) DEFAULT NULL,
  `config_theme_card_radius` varchar(8) DEFAULT NULL,
  `config_theme_dark_default` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_auto_close_on_clear` tinyint(1) NOT NULL DEFAULT 1,
  `config_rmm_prefer_tactical` tinyint(1) NOT NULL DEFAULT 1,
  `config_payroll_overtime_threshold_hours` decimal(6,2) NOT NULL DEFAULT 40.00,
  `config_payroll_overtime_multiplier` decimal(4,2) NOT NULL DEFAULT 1.50,
  `config_payroll_default_pay_frequency` varchar(20) NOT NULL DEFAULT 'biweekly',
  `config_payroll_workweek_start` varchar(10) NOT NULL DEFAULT 'period',
  `config_module_enable_payroll` tinyint(1) NOT NULL DEFAULT 0,
  `config_ticket_default_technician_id` int(11) DEFAULT NULL,
  `config_ticket_default_category_id` int(11) NOT NULL DEFAULT 0,
  `config_ticket_default_status_id` int(11) NOT NULL DEFAULT 0,
  `config_avg_resolution_exclude_projects` tinyint(1) NOT NULL DEFAULT 1,
  `config_dashboard_avg_resolution_enable` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_audit_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_redis_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_jobs_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_itsm_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_webhooks_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_workflow_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_automation_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_health_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `config_core_todo_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_core_panel_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_compliance_profile` varchar(20) NOT NULL DEFAULT 'none',
  `config_release_channel` varchar(12) NOT NULL DEFAULT 'production',
  `config_redis_host` varchar(255) NOT NULL DEFAULT '',
  `config_redis_port` int(11) NOT NULL DEFAULT 0,
  `config_redis_password` varchar(1000) NOT NULL DEFAULT '',
  `config_redis_db` int(11) NOT NULL DEFAULT 0,
  `config_redis_username` text DEFAULT NULL,
  `config_redis_tls` tinyint(1) NOT NULL DEFAULT 0,
  `config_redis_tls_verify` tinyint(1) NOT NULL DEFAULT 1,
  `config_redis_tls_ca_file` text DEFAULT NULL,
  `config_redis_tls_cert_file` text DEFAULT NULL,
  `config_redis_tls_key_file` text DEFAULT NULL,
  `config_api_rate_limit_per_minute` int(11) NOT NULL DEFAULT 120,
  `config_audit_retention_days` int(11) NOT NULL DEFAULT 365,
  `config_webhook_allowed_networks` varchar(500) NOT NULL DEFAULT '',
  `config_core_rmm_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_approve_scripts_lvl3` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_escalation_contact` text DEFAULT NULL,
  `config_vault_v3_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_vault_dek_wrap` text DEFAULT NULL,
  `config_vault_v3_prepared_at` datetime DEFAULT NULL,
  `config_rmm_remote_manage_lvl3` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_extstore_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_extstore_write_url` text DEFAULT NULL,
  `config_rmm_extstore_read_url` text DEFAULT NULL,
  `config_rmm_extstore_token` text DEFAULT NULL,
  `config_rmm_allow_linux` tinyint(1) NOT NULL DEFAULT 1,
  `config_rmm_alert_ticket_sla` tinyint(1) NOT NULL DEFAULT 0,
  `config_rmm_alert_ticket_email` tinyint(1) NOT NULL DEFAULT 0,
  `config_update_check_last_at` datetime DEFAULT NULL,
  `config_mail_template_header_html` mediumtext DEFAULT NULL,
  `config_mail_template_footer_html` mediumtext DEFAULT NULL,
  `config_module_enable_mcp` tinyint(1) NOT NULL DEFAULT 0,
  `config_mcp_issuer` varchar(255) NOT NULL DEFAULT '',
  `config_mcp_audience` varchar(255) NOT NULL DEFAULT '',
  `config_portal_display_name` varchar(200) DEFAULT NULL,
  `config_portal_logo` varchar(255) DEFAULT NULL,
  `config_portal_accent` varchar(7) DEFAULT NULL,
  PRIMARY KEY (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `shared_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `shared_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `item_active` int(1) NOT NULL,
  `item_key` varchar(255) NOT NULL,
  `item_type` varchar(255) NOT NULL,
  `item_related_id` int(11) NOT NULL,
  `item_encrypted_username` varchar(255) DEFAULT NULL,
  `item_encrypted_credential` varchar(255) DEFAULT NULL,
  `item_note` varchar(255) DEFAULT NULL,
  `item_recipient` varchar(250) DEFAULT NULL,
  `item_views` int(11) NOT NULL,
  `item_view_limit` int(11) DEFAULT NULL,
  `item_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `item_expire_at` datetime DEFAULT NULL,
  `item_client_id` int(11) NOT NULL,
  `item_encrypted_otp` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`item_id`),
  KEY `idx_shared_items_client_active_created` (`item_client_id`,`item_active`,`item_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sla_business_hours`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sla_business_hours` (
  `calendar_id` int(11) NOT NULL AUTO_INCREMENT,
  `calendar_name` varchar(150) NOT NULL,
  `calendar_timezone` varchar(64) NOT NULL DEFAULT 'UTC',
  `calendar_is_default` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sla_business_hours_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sla_business_hours_periods` (
  `period_id` int(11) NOT NULL AUTO_INCREMENT,
  `calendar_id` int(11) NOT NULL,
  `day_of_week` tinyint(4) NOT NULL,
  `open_time` time NOT NULL,
  `close_time` time NOT NULL,
  PRIMARY KEY (`period_id`),
  KEY `calendar_id` (`calendar_id`,`day_of_week`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sla_holidays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sla_holidays` (
  `holiday_id` int(11) NOT NULL AUTO_INCREMENT,
  `calendar_id` int(11) NOT NULL,
  `holiday_date` date NOT NULL,
  `holiday_name` varchar(150) DEFAULT NULL,
  PRIMARY KEY (`holiday_id`),
  KEY `calendar_id` (`calendar_id`,`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sla_policies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sla_policies` (
  `policy_id` int(11) NOT NULL AUTO_INCREMENT,
  `policy_name` varchar(150) NOT NULL,
  `policy_calendar_id` int(11) DEFAULT NULL,
  `policy_pause_status_ids` varchar(255) DEFAULT NULL,
  `policy_low_response` int(11) DEFAULT NULL,
  `policy_low_resolution` int(11) DEFAULT NULL,
  `policy_medium_response` int(11) DEFAULT NULL,
  `policy_medium_resolution` int(11) DEFAULT NULL,
  `policy_high_response` int(11) DEFAULT NULL,
  `policy_high_resolution` int(11) DEFAULT NULL,
  `policy_is_default` tinyint(4) NOT NULL DEFAULT 0,
  `policy_client_id` int(11) DEFAULT NULL,
  `policy_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`policy_id`),
  KEY `idx_sla_policies_client_id` (`policy_client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `structured_doc_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `structured_doc_types` (
  `type_id` int(11) NOT NULL AUTO_INCREMENT,
  `type_name` varchar(100) NOT NULL,
  `type_icon` varchar(40) NOT NULL DEFAULT 'fa-file-alt',
  `type_order` int(11) NOT NULL DEFAULT 0,
  `type_created_by` int(11) NOT NULL DEFAULT 0,
  `type_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `type_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `structured_doc_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `structured_doc_fields` (
  `field_id` int(11) NOT NULL AUTO_INCREMENT,
  `field_type_id` int(11) NOT NULL,
  `field_key` varchar(60) NOT NULL,
  `field_label` varchar(150) NOT NULL,
  `field_kind` varchar(20) NOT NULL DEFAULT 'text',
  `field_options_json` text DEFAULT NULL,
  `field_required` tinyint(1) NOT NULL DEFAULT 0,
  `field_order` int(11) NOT NULL DEFAULT 0,
  `field_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `field_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`field_id`),
  UNIQUE KEY `uniq_field_type_key` (`field_type_id`, `field_key`),
  KEY `idx_field_type_id` (`field_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `structured_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `structured_documents` (
  `doc_id` int(11) NOT NULL AUTO_INCREMENT,
  `doc_type_id` int(11) NOT NULL,
  `doc_client_id` int(11) NOT NULL DEFAULT 0,
  `doc_name` varchar(200) NOT NULL,
  `doc_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `doc_created_by` int(11) NOT NULL DEFAULT 0,
  `doc_updated_by` int(11) NOT NULL DEFAULT 0,
  `doc_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `doc_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `doc_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`doc_id`),
  KEY `idx_doc_client_id` (`doc_client_id`),
  KEY `idx_doc_type_id` (`doc_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `structured_document_values`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `structured_document_values` (
  `doc_id` int(11) NOT NULL,
  `field_id` int(11) NOT NULL,
  `value_text` varchar(2000) DEFAULT NULL,
  `value_enc` text DEFAULT NULL,
  `updated_by` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`doc_id`, `field_id`),
  KEY `idx_sdv_field_id` (`field_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software` (
  `software_id` int(11) NOT NULL AUTO_INCREMENT,
  `software_name` varchar(200) NOT NULL,
  `software_description` text DEFAULT NULL,
  `software_version` varchar(200) DEFAULT NULL,
  `software_type` varchar(200) NOT NULL,
  `software_license_type` varchar(200) DEFAULT NULL,
  `software_key` text DEFAULT NULL,
  `software_seats` int(11) DEFAULT NULL,
  `software_purchase_reference` varchar(200) DEFAULT NULL,
  `software_purchase` date DEFAULT NULL,
  `software_expire` date DEFAULT NULL,
  `software_notes` text DEFAULT NULL,
  `software_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `software_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `software_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `software_archived_at` datetime DEFAULT NULL,
  `software_accessed_at` datetime DEFAULT NULL,
  `software_vendor_id` int(11) DEFAULT 0,
  `software_client_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`),
  KEY `idx_software_client_archived_expire` (`software_client_id`,`software_archived_at`,`software_expire`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_assets` (
  `software_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `software_assets_ibfk_1` FOREIGN KEY (`software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE,
  CONSTRAINT `software_assets_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_contacts` (
  `software_id` int(11) NOT NULL,
  `contact_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`,`contact_id`),
  KEY `contact_id` (`contact_id`),
  CONSTRAINT `software_contacts_ibfk_1` FOREIGN KEY (`software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE,
  CONSTRAINT `software_contacts_ibfk_2` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_credentials` (
  `software_id` int(11) NOT NULL,
  `credential_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`,`credential_id`),
  KEY `credential_id` (`credential_id`),
  CONSTRAINT `software_credentials_ibfk_1` FOREIGN KEY (`software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE,
  CONSTRAINT `software_credentials_ibfk_2` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_documents` (
  `software_id` int(11) NOT NULL,
  `document_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`,`document_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `software_documents_ibfk_1` FOREIGN KEY (`software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE,
  CONSTRAINT `software_documents_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_files` (
  `software_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`software_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `software_files_ibfk_1` FOREIGN KEY (`software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE,
  CONSTRAINT `software_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_key_asset_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_key_asset_assignments` (
  `software_key_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `software_key_assigned_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`software_key_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `software_key_asset_assignments_ibfk_1` FOREIGN KEY (`software_key_id`) REFERENCES `software_keys` (`software_key_id`) ON DELETE CASCADE,
  CONSTRAINT `software_key_asset_assignments_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_key_contact_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_key_contact_assignments` (
  `software_key_id` int(11) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `software_key_assigned_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`software_key_id`,`contact_id`),
  KEY `contact_id` (`contact_id`),
  CONSTRAINT `software_key_contact_assignments_ibfk_1` FOREIGN KEY (`software_key_id`) REFERENCES `software_keys` (`software_key_id`) ON DELETE CASCADE,
  CONSTRAINT `software_key_contact_assignments_ibfk_2` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`contact_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_keys` (
  `software_key_id` int(11) NOT NULL AUTO_INCREMENT,
  `software_key` text NOT NULL,
  `software_key_software_id` int(11) NOT NULL,
  PRIMARY KEY (`software_key_id`),
  KEY `software_key_software_id` (`software_key_software_id`),
  CONSTRAINT `software_keys_ibfk_1` FOREIGN KEY (`software_key_software_id`) REFERENCES `software` (`software_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_templates` (
  `software_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `software_template_name` varchar(200) NOT NULL,
  `software_template_description` text DEFAULT NULL,
  `software_template_version` varchar(200) DEFAULT NULL,
  `software_template_type` varchar(200) NOT NULL,
  `software_template_license_type` varchar(200) DEFAULT NULL,
  `software_template_notes` text DEFAULT NULL,
  `software_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `software_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `software_template_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`software_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software_vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_vendors` (
  `software_id` int(11) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `vendor_role` enum('support','reseller','manufacturer') NOT NULL DEFAULT 'support',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`software_id`,`vendor_id`,`vendor_role`),
  KEY `idx_software_vendors_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tags` (
  `tag_id` int(11) NOT NULL AUTO_INCREMENT,
  `tag_name` varchar(200) NOT NULL,
  `tag_type` int(11) NOT NULL,
  `tag_color` varchar(200) DEFAULT NULL,
  `tag_icon` varchar(200) DEFAULT NULL,
  `tag_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `tag_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `tag_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `task_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_approvals` (
  `approval_id` int(11) NOT NULL AUTO_INCREMENT,
  `approval_scope` enum('client','internal') NOT NULL,
  `approval_type` enum('any','technical','billing','specific') NOT NULL,
  `approval_required_user_id` int(11) DEFAULT NULL,
  `approval_status` enum('pending','approved','declined') NOT NULL,
  `approval_created_by` int(11) NOT NULL,
  `approval_approved_by` varchar(255) DEFAULT NULL,
  `approval_url_key` varchar(200) NOT NULL,
  `approval_task_id` int(11) NOT NULL,
  PRIMARY KEY (`approval_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `task_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `task_templates` (
  `task_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_template_name` varchar(200) NOT NULL,
  `task_template_order` int(11) NOT NULL DEFAULT 0,
  `task_template_completion_estimate` int(11) NOT NULL DEFAULT 0,
  `task_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `task_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `task_template_archived_at` datetime DEFAULT NULL,
  `task_template_ticket_template_id` int(11) NOT NULL,
  PRIMARY KEY (`task_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tasks` (
  `task_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_name` varchar(255) NOT NULL,
  `task_status` varchar(255) DEFAULT NULL,
  `task_order` int(11) NOT NULL DEFAULT 0,
  `task_completion_estimate` int(11) NOT NULL DEFAULT 0,
  `task_completed_at` datetime DEFAULT NULL,
  `task_completed_by` int(11) DEFAULT NULL,
  `task_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `task_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `task_ticket_id` int(11) DEFAULT NULL,
  `task_project_id` int(11) DEFAULT NULL,
  `task_milestone_id` int(11) DEFAULT NULL,
  `task_assigned_to` int(11) DEFAULT NULL,
  `task_start` date DEFAULT NULL,
  `task_due` date DEFAULT NULL,
  `task_progress` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`task_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `taxes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `taxes` (
  `tax_id` int(11) NOT NULL AUTO_INCREMENT,
  `tax_name` varchar(200) NOT NULL,
  `tax_percent` float NOT NULL,
  `tax_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `tax_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `tax_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`tax_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_ai_summaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_ai_summaries` (
  `ticket_id` int(11) NOT NULL,
  `summary_html` text DEFAULT NULL,
  `based_on_reply_id` int(11) DEFAULT NULL,
  `model_used` varchar(120) DEFAULT NULL,
  `tokens` int(11) DEFAULT NULL,
  `stale` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  UNIQUE KEY `uq_ticket_ai_summaries_ticket_id` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_assets` (
  `ticket_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  PRIMARY KEY (`ticket_id`,`asset_id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `ticket_assets_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`asset_id`) ON DELETE CASCADE,
  CONSTRAINT `ticket_assets_ibfk_2` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_attachments` (
  `ticket_attachment_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_attachment_name` varchar(255) NOT NULL,
  `ticket_attachment_reference_name` varchar(255) NOT NULL,
  `ticket_attachment_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_attachment_ticket_id` int(11) NOT NULL,
  `ticket_attachment_reply_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`ticket_attachment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_automation_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_automation_rules` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `rule_name` varchar(100) NOT NULL,
  `rule_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `rule_trigger` varchar(30) NOT NULL DEFAULT 'schedule',
  `rule_cond_field` varchar(40) NOT NULL DEFAULT 'age_hours',
  `rule_cond_op` varchar(20) NOT NULL DEFAULT 'greater_than',
  `rule_cond_value` varchar(255) NOT NULL DEFAULT '',
  `rule_conditions_json` longtext DEFAULT NULL,
  `rule_action` varchar(40) NOT NULL,
  `rule_action_value` varchar(255) NOT NULL DEFAULT '',
  `rule_actions_json` longtext DEFAULT NULL,
  `rule_order` int(11) NOT NULL DEFAULT 0,
  `rule_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_automation_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_automation_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rule_id` int(11) NOT NULL,
  `rule_name` varchar(100) DEFAULT NULL,
  `trigger_type` varchar(30) NOT NULL,
  `ticket_id` int(11) DEFAULT NULL,
  `asset_id` int(11) DEFAULT NULL,
  `alert_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `rule_id` (`rule_id`),
  KEY `ticket_id` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_charges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_charges` (
  `charge_id` int(11) NOT NULL AUTO_INCREMENT,
  `charge_ticket_id` int(11) NOT NULL,
  `charge_product_id` int(11) NOT NULL DEFAULT 0,
  `charge_labor_type_id` int(11) NOT NULL DEFAULT 0,
  `charge_name` varchar(200) NOT NULL,
  `charge_description` text DEFAULT NULL,
  `charge_quantity` decimal(15,2) NOT NULL DEFAULT 1.00,
  `charge_unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `charge_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `charge_tax_id` int(11) NOT NULL DEFAULT 0,
  `charge_invoiced_at` datetime DEFAULT NULL,
  `charge_created_by` int(11) NOT NULL DEFAULT 0,
  `charge_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `charge_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`charge_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_chat_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_chat_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `sender_type` enum('agent','contact') NOT NULL,
  `sender_id` int(11) NOT NULL DEFAULT 0,
  `message` text NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  KEY `ticket_id_id` (`ticket_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_history` (
  `ticket_history_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_history_status` varchar(200) NOT NULL,
  `ticket_history_description` varchar(255) NOT NULL,
  `ticket_history_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_history_ticket_id` int(11) NOT NULL,
  PRIMARY KEY (`ticket_history_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_metrics_daily`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_metrics_daily` (
  `metric_date` date NOT NULL,
  `company_id` int(11) NOT NULL,
  `opened` int(11) DEFAULT 0,
  `resolved` int(11) DEFAULT 0,
  `closed` int(11) DEFAULT 0,
  `backlog_open` int(11) DEFAULT 0,
  UNIQUE KEY `uniq_company_date` (`company_id`,`metric_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_outtake_forms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_outtake_forms` (
  `outtake_id` int(11) NOT NULL AUTO_INCREMENT,
  `outtake_ticket_id` int(11) NOT NULL,
  `outtake_tech_notes` text DEFAULT NULL,
  `outtake_created_by` int(11) NOT NULL DEFAULT 0,
  `outtake_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `outtake_sign_token` varchar(64) DEFAULT NULL,
  `outtake_signed_name` varchar(200) DEFAULT NULL,
  `outtake_signed_at` datetime DEFAULT NULL,
  `outtake_signature` longtext DEFAULT NULL,
  PRIMARY KEY (`outtake_id`),
  KEY `outtake_ticket_id` (`outtake_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_replies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_replies` (
  `ticket_reply_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_reply` longtext NOT NULL,
  `ticket_reply_type` varchar(20) NOT NULL,
  `ticket_reply_time_worked` time DEFAULT NULL,
  `ticket_reply_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_reply_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `ticket_reply_archived_at` datetime DEFAULT NULL,
  `ticket_reply_by` int(11) NOT NULL,
  `ticket_reply_ticket_id` int(11) NOT NULL,
  `ticket_reply_onsite` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_reply_labor_type_id` int(11) DEFAULT NULL,
  `ticket_reply_emailed` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_reply_mail_message_id` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`ticket_reply_id`),
  KEY `idx_ticket_replies_ticket_archived` (`ticket_reply_ticket_id`,`ticket_reply_archived_at`),
  KEY `idx_ticket_reply_mail_message_id` (`ticket_reply_mail_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_saved_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_saved_views` (
  `ticket_saved_view_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_saved_view_name` varchar(100) NOT NULL,
  `ticket_saved_view_icon` varchar(50) NOT NULL DEFAULT 'fa-filter',
  `ticket_saved_view_query` text NOT NULL,
  `ticket_saved_view_user_id` int(11) NOT NULL DEFAULT 0,
  `ticket_saved_view_order` int(11) NOT NULL DEFAULT 0,
  `ticket_saved_view_created_at` datetime DEFAULT current_timestamp(),
  `ticket_saved_view_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`ticket_saved_view_id`),
  KEY `ticket_saved_view_user_id` (`ticket_saved_view_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_schedules` (
  `schedule_id` int(11) NOT NULL AUTO_INCREMENT,
  `schedule_ticket_id` int(11) NOT NULL,
  `schedule_start` datetime NOT NULL,
  `schedule_end` datetime DEFAULT NULL,
  `schedule_onsite` tinyint(1) DEFAULT 0,
  `schedule_tech_id` int(11) DEFAULT 0,
  `schedule_notes` text DEFAULT NULL,
  `schedule_created_by` int(11) DEFAULT 0,
  `schedule_created_at` datetime DEFAULT current_timestamp(),
  `schedule_archived_at` datetime DEFAULT NULL,
  `schedule_outlook_event_id` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`schedule_id`),
  KEY `idx_ticket` (`schedule_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_sla_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_sla_events` (
  `event_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `event_type` varchar(20) NOT NULL,
  `from_status` int(11) DEFAULT NULL,
  `to_status` int(11) DEFAULT NULL,
  `event_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  KEY `ticket_id` (`ticket_id`,`event_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_statuses` (
  `ticket_status_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_status_name` varchar(200) NOT NULL,
  `ticket_status_color` varchar(200) NOT NULL,
  `ticket_status_active` tinyint(1) NOT NULL DEFAULT 1,
  `ticket_status_order` int(11) NOT NULL DEFAULT 0,
  `ticket_status_pauses_sla` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ticket_status_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_tags` (
  `ticket_tag_ticket_id` int(11) NOT NULL,
  `ticket_tag_tag_id` int(11) NOT NULL,
  PRIMARY KEY (`ticket_tag_ticket_id`,`ticket_tag_tag_id`),
  KEY `fk_ticket_tag_tag` (`ticket_tag_tag_id`),
  CONSTRAINT `fk_ticket_tag_tag` FOREIGN KEY (`ticket_tag_tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ticket_tag_ticket` FOREIGN KEY (`ticket_tag_ticket_id`) REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_tags` (
  `user_tag_user_id` int(11) NOT NULL,
  `user_tag_tag_id` int(11) NOT NULL,
  PRIMARY KEY (`user_tag_user_id`,`user_tag_tag_id`),
  KEY `fk_user_tag_tag` (`user_tag_tag_id`),
  CONSTRAINT `fk_user_tag_tag` FOREIGN KEY (`user_tag_tag_id`) REFERENCES `tags` (`tag_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_tag_user` FOREIGN KEY (`user_tag_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_techs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_techs` (
  `tech_id` int(11) NOT NULL AUTO_INCREMENT,
  `tech_ticket_id` int(11) NOT NULL,
  `tech_user_id` int(11) NOT NULL,
  `tech_created_by` int(11) DEFAULT 0,
  `tech_created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`tech_id`),
  UNIQUE KEY `uq_ticket_user` (`tech_ticket_id`,`tech_user_id`),
  KEY `idx_ticket` (`tech_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_templates` (
  `ticket_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_template_name` varchar(200) NOT NULL,
  `ticket_template_description` text DEFAULT NULL,
  `ticket_template_subject` varchar(500) DEFAULT NULL,
  `ticket_template_details` longtext DEFAULT NULL,
  `ticket_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `ticket_template_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`ticket_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_view_defaults`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_view_defaults` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `view_id` int(11) NOT NULL,
  `scope` enum('personal','shared') NOT NULL DEFAULT 'personal',
  `set_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_view_default` (`user_id`,`scope`),
  KEY `view_id` (`view_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_views` (
  `view_id` int(11) NOT NULL AUTO_INCREMENT,
  `view_ticket_id` int(11) NOT NULL,
  `view_user_id` int(11) NOT NULL,
  `view_timestamp` datetime NOT NULL,
  PRIMARY KEY (`view_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_watchers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_watchers` (
  `watcher_id` int(11) NOT NULL AUTO_INCREMENT,
  `watcher_name` varchar(255) DEFAULT NULL,
  `watcher_email` varchar(255) NOT NULL,
  `watcher_ticket_id` int(11) NOT NULL,
  PRIMARY KEY (`watcher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_worksheet_responses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_worksheet_responses` (
  `response_id` int(11) NOT NULL AUTO_INCREMENT,
  `response_worksheet_id` int(11) NOT NULL,
  `response_field_id` int(11) NOT NULL,
  `response_value` text DEFAULT NULL,
  PRIMARY KEY (`response_id`),
  KEY `response_worksheet_id` (`response_worksheet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ticket_worksheets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_worksheets` (
  `worksheet_id` int(11) NOT NULL AUTO_INCREMENT,
  `worksheet_ticket_id` int(11) NOT NULL,
  `worksheet_template_id` int(11) DEFAULT NULL,
  `worksheet_created_by` int(11) NOT NULL DEFAULT 0,
  `worksheet_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `worksheet_completed_at` datetime DEFAULT NULL,
  `worksheet_signature` longtext DEFAULT NULL,
  `worksheet_signed_name` varchar(200) DEFAULT NULL,
  `worksheet_signed_at` datetime DEFAULT NULL,
  `worksheet_sign_token` varchar(64) DEFAULT NULL,
  `worksheet_is_outtake` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`worksheet_id`),
  KEY `worksheet_ticket_id` (`worksheet_ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `ticket_id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_prefix` varchar(200) DEFAULT NULL,
  `ticket_number` int(11) NOT NULL,
  `ticket_source` varchar(255) DEFAULT NULL COMMENT 'Where the Ticket Came from\r\nEmail, Client Portal, In-App, Project Template',
  `ticket_mailbox_id` int(11) DEFAULT NULL,
  `ticket_category` varchar(200) DEFAULT NULL,
  `ticket_subject` varchar(500) NOT NULL,
  `ticket_details` longtext NOT NULL,
  `ticket_priority` varchar(200) DEFAULT NULL,
  `ticket_status` int(11) NOT NULL,
  `ticket_billable` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_billable_overridden` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_schedule` datetime DEFAULT NULL,
  `ticket_onsite` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_vendor_ticket_number` varchar(255) DEFAULT NULL,
  `ticket_feedback` varchar(200) DEFAULT NULL,
  `ticket_csat_rating` tinyint(4) DEFAULT NULL COMMENT '1-5 CSAT star rating, NULL = not yet rated',
  `ticket_csat_comment` text DEFAULT NULL,
  `ticket_csat_rated_at` datetime DEFAULT NULL,
  `ticket_csat_public_approved` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_csat_reminded_at` datetime DEFAULT NULL,
  `ticket_url_key` varchar(200) DEFAULT NULL,
  `ticket_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ticket_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `ticket_due_at` datetime DEFAULT NULL,
  `ticket_resolved_at` datetime DEFAULT NULL,
  `ticket_resolution_started_at` datetime DEFAULT NULL,
  `ticket_archived_at` datetime DEFAULT NULL,
  `ticket_first_response_at` datetime DEFAULT NULL,
  `ticket_closed_at` datetime DEFAULT NULL,
  `ticket_created_by` int(11) NOT NULL,
  `ticket_assigned_to` int(11) NOT NULL DEFAULT 0,
  `ticket_closed_by` int(11) NOT NULL DEFAULT 0,
  `ticket_merged_into_id` int(11) DEFAULT NULL,
  `ticket_parent_id` int(11) DEFAULT NULL,
  `ticket_vendor_id` int(11) NOT NULL DEFAULT 0,
  `ticket_client_id` int(11) NOT NULL DEFAULT 0,
  `ticket_contact_id` int(11) NOT NULL DEFAULT 0,
  `ticket_location_id` int(11) NOT NULL DEFAULT 0,
  `ticket_asset_id` int(11) NOT NULL DEFAULT 0,
  `ticket_quote_id` int(11) NOT NULL DEFAULT 0,
  `ticket_invoice_id` int(11) NOT NULL DEFAULT 0,
  `ticket_project_id` int(11) NOT NULL DEFAULT 0,
  `ticket_recurring_ticket_id` int(11) DEFAULT 0,
  `ticket_order` int(11) NOT NULL DEFAULT 0,
  `ticket_schedule_end` datetime DEFAULT NULL,
  `ticket_appointment_notes` text DEFAULT NULL,
  `ticket_contract_id` int(11) DEFAULT NULL,
  `ticket_sla_response_due` datetime DEFAULT NULL,
  `ticket_sla_resolution_due` datetime DEFAULT NULL,
  `ticket_outlook_event_id` varchar(255) DEFAULT NULL,
  `ticket_initial_issue_reply_id` int(11) DEFAULT NULL,
  `ticket_sla_policy_id` int(11) DEFAULT NULL,
  `ticket_sla_paused_seconds` int(11) NOT NULL DEFAULT 0,
  `ticket_sla_paused_at` datetime DEFAULT NULL,
  `ticket_sla_response_met` tinyint(4) DEFAULT NULL,
  `ticket_sla_resolution_met` tinyint(4) DEFAULT NULL,
  `ticket_delivery_method` varchar(20) DEFAULT NULL,
  `ticket_problem_id` int(11) DEFAULT NULL,
  `ticket_mail_message_id` varchar(255) DEFAULT NULL,
  `ticket_rmm_sourced` tinyint(1) NOT NULL DEFAULT 0,
  `ticket_counts_sla` tinyint(1) NOT NULL DEFAULT 1,
  `ticket_send_email` tinyint(1) NOT NULL DEFAULT 1,
  `ticket_sla_started_at` datetime DEFAULT NULL,
  `ticket_catalog_item_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`ticket_id`),
  UNIQUE KEY `uniq_tickets_prefix_number` (`ticket_prefix`,`ticket_number`),
  KEY `idx_tickets_client_archived_updated` (`ticket_client_id`,`ticket_archived_at`,`ticket_updated_at`),
  KEY `idx_tickets_problem` (`ticket_problem_id`),
  KEY `idx_ticket_mail_message_id` (`ticket_mail_message_id`),
  KEY `idx_tickets_catalog_item` (`ticket_catalog_item_id`,`ticket_created_at`),
  KEY `idx_tickets_parent_id` (`ticket_parent_id`),
  KEY `idx_tickets_assigned_closed` (`ticket_assigned_to`,`ticket_closed_at`),
  KEY `idx_tickets_contact` (`ticket_contact_id`),
  KEY `idx_tickets_number` (`ticket_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `todo_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `todo_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `owner_user_id` int(11) NOT NULL,
  `title` varchar(500) NOT NULL,
  `notes` text DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `starred` tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `status` varchar(8) NOT NULL DEFAULT 'todo',
  `position` int(11) NOT NULL DEFAULT 0,
  `priority` tinyint(4) NOT NULL DEFAULT 0,
  `list_name` varchar(100) DEFAULT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_todo_owner_state` (`owner_user_id`,`deleted_at`,`completed_at`),
  KEY `idx_todo_owner_updated` (`owner_user_id`,`updated_at`),
  KEY `idx_todo_owner_board` (`owner_user_id`,`deleted_at`,`parent_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
--
-- RivetCore migrations 0066 to 0072 (rc.86): the Security module (foundation, ClamAV, configuration management, dashboard, wiring, agent config jobs). Every switch is off by default.
--
DROP TABLE IF EXISTS `clamav_job`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clamav_job` (
  `job_id` char(36) NOT NULL,
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `type` varchar(20) NOT NULL,
  `source` varchar(12) NOT NULL DEFAULT 'manual',
  `intent` varchar(14) NOT NULL DEFAULT '',
  `ref_id` bigint(20) DEFAULT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `applied_at` datetime DEFAULT NULL,
  `result` varchar(12) DEFAULT NULL,
  `scanned_files` int(11) DEFAULT NULL,
  `infected_files` int(11) DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `apply_attempts` smallint(6) NOT NULL DEFAULT 0,
  `apply_done_at` datetime DEFAULT NULL,
  `apply_token` char(16) DEFAULT NULL,
  `apply_not_before` datetime DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  KEY `idx_clamav_job_device` (`device_id`,`type`,`applied_at`),
  KEY `idx_clamav_job_client` (`client_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clamav_quarantine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clamav_quarantine` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `item_id` char(32) NOT NULL,
  `original_path` varchar(1024) NOT NULL,
  `sha256` char(64) NOT NULL DEFAULT '',
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `threat` varchar(120) NOT NULL DEFAULT '',
  `status` varchar(14) NOT NULL DEFAULT 'quarantined',
  `finding_id` bigint(20) DEFAULT NULL,
  `quarantined_by` int(11) DEFAULT NULL,
  `quarantined_at` datetime NOT NULL,
  `status_by` int(11) DEFAULT NULL,
  `status_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clamav_quarantine_item` (`device_id`,`item_id`),
  KEY `idx_clamav_quarantine_client` (`client_id`,`status`,`quarantined_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clamav_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clamav_schedule` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `paths` varchar(1024) NOT NULL,
  `recurse` tinyint(4) NOT NULL DEFAULT 1,
  `interval_hours` int(11) NOT NULL DEFAULT 24,
  `enabled` tinyint(4) NOT NULL DEFAULT 1,
  `last_run_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_clamav_schedule_due` (`enabled`,`last_run_at`),
  KEY `idx_clamav_schedule_device` (`client_id`,`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_alert_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_alert_state` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `dedupe_key` varchar(120) NOT NULL,
  `episode` int(11) NOT NULL DEFAULT 1,
  `kind` varchar(16) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `finding_id` bigint(20) DEFAULT NULL,
  `severity` varchar(10) NOT NULL DEFAULT 'error',
  `alert_id` bigint(20) NOT NULL DEFAULT 0,
  `opened_at` datetime NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_alert_state` (`client_id`,`dedupe_key`,`episode`),
  KEY `idx_security_alert_active` (`kind`,`resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_applied`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_applied` (
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `profile_id` bigint(20) NOT NULL,
  `revision_id` bigint(20) NOT NULL,
  `content_hash` char(64) NOT NULL,
  `verified_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`,`device_id`,`profile_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_approval`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_approval` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `revision_id` bigint(20) NOT NULL,
  `status` varchar(12) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `requested_role` varchar(32) NOT NULL,
  `decided_by` int(11) DEFAULT NULL,
  `decided_role` varchar(32) DEFAULT NULL,
  `reason` varchar(300) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `decided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_approval` (`client_id`,`revision_id`),
  KEY `idx_security_config_approval_status` (`client_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_deployment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_deployment` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `revision_id` bigint(20) NOT NULL,
  `state` varchar(18) NOT NULL DEFAULT 'draft',
  `scheduled_at` datetime DEFAULT NULL,
  `promoted_at` datetime DEFAULT NULL,
  `rollback_of` bigint(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_security_config_deployment_state` (`client_id`,`state`,`scheduled_at`),
  KEY `idx_security_config_deployment_revision` (`client_id`,`revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_deployment_device`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_deployment_device` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `deployment_id` bigint(20) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `wave` varchar(5) NOT NULL DEFAULT 'main',
  `state` varchar(18) NOT NULL DEFAULT 'draft',
  `previous_revision_id` bigint(20) DEFAULT NULL,
  `verified_hash` char(64) DEFAULT NULL,
  `error` varchar(300) NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_deployment_device` (`client_id`,`deployment_id`,`device_id`),
  KEY `idx_security_config_dd_device` (`client_id`,`device_id`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_drift`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_drift` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `profile_id` bigint(20) NOT NULL,
  `revision_id` bigint(20) NOT NULL,
  `expected_hash` char(64) NOT NULL,
  `reported_hash` char(64) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'open',
  `first_seen` datetime NOT NULL,
  `last_seen` datetime NOT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_drift` (`client_id`,`device_id`,`profile_id`),
  KEY `idx_security_config_drift_status` (`client_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_job`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_job` (
  `job_id` char(36) NOT NULL,
  `batch` char(36) NOT NULL,
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `kind` varchar(5) NOT NULL,
  `deployment_id` bigint(20) NOT NULL DEFAULT 0,
  `profile_id` bigint(20) NOT NULL DEFAULT 0,
  `file` varchar(40) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL,
  PRIMARY KEY (`job_id`),
  KEY `idx_security_config_job_batch` (`batch`),
  KEY `idx_security_config_job_device` (`client_id`,`device_id`,`kind`,`applied_at`),
  KEY `idx_security_config_job_dep` (`client_id`,`deployment_id`,`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_profile` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `name` varchar(120) NOT NULL,
  `schema_version` int(11) NOT NULL DEFAULT 1,
  `format` varchar(8) NOT NULL,
  `layer` varchar(8) NOT NULL,
  `layer_ref` varchar(24) NOT NULL DEFAULT '',
  `body` mediumtext NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'draft',
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_profile` (`client_id`,`provider`,`name`),
  KEY `idx_security_config_profile_layer` (`client_id`,`provider`,`layer`,`layer_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_revision`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_revision` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `profile_id` bigint(20) NOT NULL,
  `number` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `schema_version` int(11) NOT NULL,
  `format` varchar(8) NOT NULL,
  `layer` varchar(8) NOT NULL,
  `layer_ref` varchar(24) NOT NULL DEFAULT '',
  `body` mediumtext NOT NULL,
  `content_hash` char(64) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_by_role` varchar(32) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_revision` (`client_id`,`profile_id`,`number`),
  KEY `idx_security_config_revision_hash` (`client_id`,`content_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_setting` (
  `client_id` int(11) NOT NULL,
  `name` varchar(40) NOT NULL,
  `value_json` mediumtext NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_device_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_device_state` (
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `installed_version` varchar(64) DEFAULT NULL,
  `service_health` varchar(10) NOT NULL DEFAULT 'unknown',
  `signatures_updated_at` datetime DEFAULT NULL,
  `rules_updated_at` datetime DEFAULT NULL,
  `last_seen` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`client_id`,`device_id`,`provider`),
  KEY `idx_security_state_provider` (`client_id`,`provider`,`service_health`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_finding`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_finding` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `external_id` varchar(190) NOT NULL,
  `device_id` bigint(20) DEFAULT NULL,
  `severity` varchar(10) NOT NULL DEFAULT 'info',
  `kind` varchar(64) NOT NULL DEFAULT '',
  `title` varchar(300) NOT NULL DEFAULT '',
  `ref_url` varchar(500) NOT NULL DEFAULT '',
  `first_seen` datetime NOT NULL,
  `last_seen` datetime NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'open',
  `status_by` int(11) DEFAULT NULL,
  `status_at` datetime DEFAULT NULL,
  `suspended_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_finding` (`client_id`,`provider`,`external_id`),
  KEY `idx_security_finding_status` (`client_id`,`status`,`severity`),
  KEY `idx_security_finding_device` (`client_id`,`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clamav_alert_pending`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clamav_alert_pending` (
  `client_id` int(11) NOT NULL,
  `dedupe_key` varchar(190) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `finding_id` bigint(20) DEFAULT NULL,
  `severity` varchar(8) NOT NULL,
  `title` varchar(300) NOT NULL,
  `fields_json` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `attempts` smallint(6) NOT NULL DEFAULT 0,
  `next_try` datetime NOT NULL,
  PRIMARY KEY (`client_id`,`dedupe_key`),
  KEY `idx_clamav_alert_pending_next` (`next_try`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clamav_finding_detail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clamav_finding_detail` (
  `finding_id` bigint(20) NOT NULL,
  `sha256` char(64) NOT NULL DEFAULT '',
  `unverified` tinyint(4) NOT NULL DEFAULT 0,
  `path` text DEFAULT NULL,
  `outcome` varchar(32) NOT NULL DEFAULT '',
  `outcome_reason` varchar(40) NOT NULL DEFAULT '',
  `links_remaining` int(11) DEFAULT NULL,
  `outcome_job_id` char(36) DEFAULT NULL,
  `outcome_at` datetime DEFAULT NULL,
  `verified` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`finding_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_config_editor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_config_editor` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `profile_id` bigint(20) NOT NULL,
  `revision_id` bigint(20) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL,
  `role` varchar(32) NOT NULL,
  `edited_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_config_editor` (`client_id`,`profile_id`,`revision_id`,`user_id`),
  KEY `idx_security_config_editor_revision` (`client_id`,`revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_wazuh_group_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_wazuh_group_map` (
  `group_name` varchar(128) NOT NULL,
  `client_id` int(11) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`group_name`),
  KEY `idx_security_wazuh_group_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_wazuh_suggestion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_wazuh_suggestion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `connection_key` varchar(80) NOT NULL,
  `agent_id` varchar(64) NOT NULL,
  `agent_name` varchar(190) NOT NULL DEFAULT '',
  `client_id` int(11) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `decided_by` int(11) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_wazuh_suggestion` (`connection_key`,`agent_id`,`device_id`),
  KEY `idx_security_wazuh_suggestion_state` (`state`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_wazuh_sync_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_wazuh_sync_state` (
  `client_id` int(11) NOT NULL,
  `last_attempt_at` datetime NOT NULL,
  `last_success_at` datetime DEFAULT NULL,
  `agents_total` int(11) NOT NULL DEFAULT 0,
  `agents_matched` int(11) NOT NULL DEFAULT 0,
  `agents_ambiguous` int(11) NOT NULL DEFAULT 0,
  `agents_unmatched` int(11) NOT NULL DEFAULT 0,
  `findings_read` int(11) NOT NULL DEFAULT 0,
  `last_error` varchar(255) DEFAULT NULL,
  `hold_reason` varchar(40) DEFAULT NULL,
  `hold_since` datetime DEFAULT NULL,
  `hold_count` int(11) NOT NULL DEFAULT 0,
  `kinds_json` text DEFAULT NULL,
  `waiting_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_integration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_integration` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `enabled` tinyint(4) NOT NULL DEFAULT 1,
  `settings_json` mediumtext DEFAULT NULL,
  `secrets_enc` mediumtext DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `row_version` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_security_integration` (`client_id`,`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_job_run`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_job_run` (
  `name` varchar(32) NOT NULL,
  `last_run_at` datetime NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_provider_health`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_provider_health` (
  `client_id` int(11) NOT NULL,
  `provider` varchar(32) NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'unknown',
  `message` varchar(300) NOT NULL DEFAULT '',
  `checked_at` datetime NOT NULL,
  `failure_streak` int(11) NOT NULL DEFAULT 0,
  `window_started_at` datetime DEFAULT NULL,
  `window_failures` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`client_id`,`provider`),
  KEY `idx_security_health_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `security_wazuh_link`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_wazuh_link` (
  `client_id` int(11) NOT NULL,
  `agent_id` varchar(64) NOT NULL,
  `device_id` bigint(20) NOT NULL,
  `linked_at` datetime NOT NULL,
  `connection_key` varchar(80) NOT NULL DEFAULT '',
  `agent_name` varchar(190) NOT NULL DEFAULT '',
  `agent_registered` varchar(40) NOT NULL DEFAULT '',
  `suspended_at` datetime DEFAULT NULL,
  `missing_count` int(11) NOT NULL DEFAULT 0,
  `missing_since` datetime DEFAULT NULL,
  `suspended_reason` varchar(20) NOT NULL DEFAULT '',
  PRIMARY KEY (`client_id`,`agent_id`),
  UNIQUE KEY `uq_security_wazuh_device` (`client_id`,`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `transfers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `transfers` (
  `transfer_id` int(11) NOT NULL AUTO_INCREMENT,
  `transfer_method` varchar(200) DEFAULT NULL,
  `transfer_notes` text DEFAULT NULL,
  `transfer_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `transfer_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `transfer_archived_at` datetime DEFAULT NULL,
  `transfer_expense_id` int(11) NOT NULL,
  `transfer_revenue_id` int(11) NOT NULL,
  PRIMARY KEY (`transfer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trips` (
  `trip_id` int(11) NOT NULL AUTO_INCREMENT,
  `trip_date` date NOT NULL,
  `trip_purpose` varchar(200) NOT NULL,
  `trip_source` varchar(200) NOT NULL,
  `trip_destination` varchar(200) NOT NULL,
  `trip_start_odometer` int(11) DEFAULT NULL,
  `trip_end_odmeter` int(11) DEFAULT NULL,
  `trip_miles` float(15,1) NOT NULL,
  `round_trip` int(1) NOT NULL,
  `trip_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `trip_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `trip_archived_at` datetime DEFAULT NULL,
  `trip_user_id` int(11) NOT NULL DEFAULT 0,
  `trip_client_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`trip_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unifi_integrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `unifi_integrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'local',
  `host` varchar(255) NOT NULL DEFAULT '',
  `port` int(11) NOT NULL DEFAULT 443,
  `api_key_enc` text NOT NULL,
  `verify_ssl` tinyint(1) NOT NULL DEFAULT 1,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `microsoft_integrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `microsoft_integrations` (
  `microsoft_integration_id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` int(11) NOT NULL,
  `tenant_id` varchar(100) DEFAULT NULL,
  `azure_client_id` varchar(100) DEFAULT NULL,
  `client_secret_enc` text DEFAULT NULL,
  `sync_scope` varchar(20) NOT NULL DEFAULT 'read_only',
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `intune_sync_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `directory_sync_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `last_test_at` datetime DEFAULT NULL,
  `last_test_success` tinyint(1) DEFAULT NULL,
  `last_test_error` varchar(500) DEFAULT NULL,
  `last_test_error_code` varchar(40) DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `last_directory_sync_at` datetime DEFAULT NULL,
  `token_cache_enc` text DEFAULT NULL,
  `token_expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT 0,
  PRIMARY KEY (`microsoft_integration_id`),
  UNIQUE KEY `uniq_microsoft_integrations_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_intune_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_intune_links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `microsoft_integration_id` int(11) NOT NULL,
  `intune_device_id` varchar(100) NOT NULL,
  `azure_ad_device_id` varchar(100) DEFAULT NULL,
  `hostname` varchar(200) DEFAULT NULL,
  `serial_number` varchar(200) DEFAULT NULL,
  `os_name` varchar(100) DEFAULT NULL,
  `manufacturer` varchar(200) DEFAULT NULL,
  `model` varchar(200) DEFAULT NULL,
  `management_agent` varchar(100) DEFAULT NULL,
  `compliance_state` varchar(50) DEFAULT NULL,
  `is_encrypted` tinyint(1) DEFAULT NULL,
  `primary_user_upn` varchar(200) DEFAULT NULL,
  `enrolled_at` datetime DEFAULT NULL,
  `intune_last_sync_at` datetime DEFAULT NULL,
  `last_sync` datetime DEFAULT NULL,
  `raw_data_json` longtext DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_integration` (`asset_id`,`microsoft_integration_id`),
  KEY `intune_device_id` (`intune_device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `intune_sync_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `intune_sync_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `microsoft_integration_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL DEFAULT 0,
  `started_at` datetime DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  `status` varchar(20) DEFAULT 'running',
  `devices_created` int(11) DEFAULT 0,
  `devices_updated` int(11) DEFAULT 0,
  `devices_matched` int(11) DEFAULT 0,
  `devices_skipped` int(11) DEFAULT 0,
  `errors` text DEFAULT NULL,
  `error_code` varchar(40) DEFAULT NULL,
  `triggered_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_intune_sync_log_integration` (`microsoft_integration_id`,`started_at`),
  KEY `idx_intune_sync_log_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unifi_site_mappings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `unifi_site_mappings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `integration_id` int(11) NOT NULL,
  `unifi_site_id` varchar(100) NOT NULL,
  `unifi_site_name` varchar(200) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `integration_site` (`integration_id`,`unifi_site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `pax8_integrations`;
CREATE TABLE `pax8_integrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_id` varchar(255) DEFAULT NULL,
  `client_secret_enc` text DEFAULT NULL,
  `access_token_enc` text DEFAULT NULL,
  `token_expires_at` datetime DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `billing_sync_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `last_synced_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `pax8_client_map`;
CREATE TABLE `pax8_client_map` (
  `map_id` int(11) NOT NULL AUTO_INCREMENT,
  `pax8_company_id` varchar(64) NOT NULL,
  `pax8_company_name` varchar(255) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `billing_sync_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `recurring_invoice_id` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`map_id`),
  UNIQUE KEY `uniq_pax8_company` (`pax8_company_id`),
  KEY `idx_pax8_map_client` (`client_id`),
  KEY `idx_pax8_map_recurring_invoice` (`recurring_invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `pax8_subscriptions`;
CREATE TABLE `pax8_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pax8_subscription_id` varchar(64) NOT NULL,
  `pax8_company_id` varchar(64) NOT NULL,
  `client_id` int(11) DEFAULT NULL,
  `product_name` varchar(255) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `unit_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `billing_term` varchar(20) DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  `synced_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pax8_subscription` (`pax8_subscription_id`),
  KEY `idx_pax8_sub_company` (`pax8_company_id`),
  KEY `idx_pax8_sub_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
DROP TABLE IF EXISTS `pax8_billing_rules`;
CREATE TABLE `pax8_billing_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_name` varchar(255) NOT NULL,
  `pricing_mode` enum('fixed','markup') NOT NULL DEFAULT 'markup',
  `sell_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `markup_percent` decimal(6,2) NOT NULL DEFAULT 0.00,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pax8_billing_rule_product` (`product_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unifi_sync_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `unifi_sync_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `integration_id` int(11) NOT NULL,
  `started_at` datetime DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  `status` varchar(20) DEFAULT 'running',
  `devices_created` int(11) DEFAULT 0,
  `devices_updated` int(11) DEFAULT 0,
  `devices_matched` int(11) DEFAULT 0,
  `devices_skipped` int(11) DEFAULT 0,
  `wifi_created` int(11) DEFAULT 0,
  `wifi_updated` int(11) DEFAULT 0,
  `wifi_skipped` int(11) DEFAULT 0,
  `networks_created` int(11) DEFAULT 0,
  `networks_updated` int(11) DEFAULT 0,
  `networks_skipped` int(11) DEFAULT 0,
  `errors` text DEFAULT NULL,
  `triggered_by` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_client_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_client_permissions` (
  `user_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_passkeys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_passkeys` (
  `passkey_id` int(11) NOT NULL AUTO_INCREMENT,
  `passkey_user_id` int(11) NOT NULL,
  `passkey_name` varchar(200) NOT NULL DEFAULT 'Passkey',
  `passkey_credential_id` varchar(1024) NOT NULL,
  `passkey_public_key` text NOT NULL,
  `passkey_sign_count` int(11) NOT NULL DEFAULT 0,
  `passkey_aaguid` varchar(36) NOT NULL DEFAULT '',
  `passkey_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `passkey_last_used_at` datetime DEFAULT NULL,
  PRIMARY KEY (`passkey_id`),
  KEY `passkey_user_id` (`passkey_user_id`),
  KEY `passkey_credential_id` (`passkey_credential_id`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_recovery_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_recovery_codes` (
  `code_id` int(11) NOT NULL AUTO_INCREMENT,
  `code_user_id` int(11) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `code_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `code_used_at` datetime DEFAULT NULL,
  `code_used_ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`code_id`),
  KEY `idx_recovery_codes_user` (`code_user_id`,`code_used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_role_permissions` (
  `user_role_id` int(11) NOT NULL,
  `module_id` int(11) NOT NULL,
  `user_role_permission_level` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles` (
  `role_id` int(11) NOT NULL AUTO_INCREMENT,
  `role_name` varchar(200) NOT NULL,
  `role_description` varchar(200) DEFAULT NULL,
  `role_type` tinyint(1) NOT NULL DEFAULT 1,
  `role_is_admin` tinyint(1) NOT NULL DEFAULT 0,
  `role_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `role_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `role_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_sessions` (
  `session_row_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `session_user_id` int(11) NOT NULL,
  `session_hash` char(64) NOT NULL,
  `session_ip` varchar(64) DEFAULT NULL,
  `session_user_agent` varchar(255) DEFAULT NULL,
  `session_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `session_last_seen_at` datetime NOT NULL DEFAULT current_timestamp(),
  `session_revoked_at` datetime DEFAULT NULL,
  `session_revoked_reason` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`session_row_id`),
  UNIQUE KEY `uq_user_sessions_hash` (`session_hash`),
  KEY `idx_user_sessions_user` (`session_user_id`,`session_revoked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_settings` (
  `user_id` int(11) NOT NULL,
  `user_config_force_mfa` tinyint(1) NOT NULL DEFAULT 0,
  `user_config_records_per_page` int(11) NOT NULL DEFAULT 10,
  `user_config_dashboard_financial_enable` tinyint(1) NOT NULL DEFAULT 0,
  `user_config_dashboard_technical_enable` tinyint(1) NOT NULL DEFAULT 0,
  `user_config_calendar_first_day` tinyint(1) NOT NULL DEFAULT 0,
  `user_config_signature` longtext DEFAULT NULL,
  `user_config_theme_dark` tinyint(1) NOT NULL DEFAULT 0,
  `user_config_push_types` text DEFAULT NULL,
  `user_config_inapp_muted_types` text DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_name` varchar(200) NOT NULL,
  `user_title` varchar(200) DEFAULT NULL,
  `user_phone` varchar(50) DEFAULT NULL,
  `user_email` varchar(200) NOT NULL,
  `user_password` varchar(200) NOT NULL,
  `user_auth_method` varchar(200) NOT NULL DEFAULT 'local',
  `user_type` tinyint(1) NOT NULL DEFAULT 1,
  `user_status` tinyint(1) NOT NULL DEFAULT 1,
  `user_token` text DEFAULT NULL,
  `user_password_reset_token` varchar(200) DEFAULT NULL,
  `user_password_reset_token_expire` datetime DEFAULT NULL,
  `user_session_version` int(11) NOT NULL DEFAULT 0,
  `user_avatar` varchar(200) DEFAULT NULL,
  `user_specific_encryption_ciphertext` text DEFAULT NULL,
  `user_php_session` varchar(255) DEFAULT NULL,
  `user_extension_key` varchar(18) DEFAULT NULL,
  `user_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `user_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `user_archived_at` datetime DEFAULT NULL,
  `user_outlook_refresh_token` text DEFAULT NULL,
  `user_outlook_access_token` text DEFAULT NULL,
  `user_outlook_token_expires` datetime DEFAULT NULL,
  `user_color` varchar(7) DEFAULT NULL,
  `user_role_id` int(11) DEFAULT 0,
  `user_failed_login_count` smallint(6) NOT NULL DEFAULT 0,
  `user_failed_login_at` datetime DEFAULT NULL,
  `user_passkey_enc_ciphertext` varchar(300) DEFAULT NULL,
  `user_passkey_enc_iv` varchar(64) DEFAULT NULL,
  `user_passkey_bootstrap_key` varchar(64) DEFAULT NULL,
  `user_oidc_issuer` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `user_oidc_subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `user_calendar_token_hash` char(64) DEFAULT NULL,
  `user_calendar_token_rotated_at` datetime DEFAULT NULL,
  `user_calendar_legacy_until` datetime DEFAULT NULL,
  `user_staff_email_key` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci GENERATED ALWAYS AS (IF(`user_type` = 1 AND `user_email` <> '', `user_email`, NULL)) VIRTUAL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uniq_user_oidc` (`user_oidc_issuer`, `user_oidc_subject`),
  UNIQUE KEY `uniq_users_staff_email` (`user_staff_email_key`),
  KEY `idx_users_calendar_token` (`user_calendar_token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendor_credentials` (
  `vendor_id` int(11) NOT NULL,
  `credential_id` int(11) NOT NULL,
  PRIMARY KEY (`vendor_id`,`credential_id`),
  KEY `credential_id` (`credential_id`),
  CONSTRAINT `vendor_credentials_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`vendor_id`) ON DELETE CASCADE,
  CONSTRAINT `vendor_credentials_ibfk_2` FOREIGN KEY (`credential_id`) REFERENCES `credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendor_documents` (
  `vendor_id` int(11) NOT NULL,
  `document_id` int(11) NOT NULL,
  PRIMARY KEY (`vendor_id`,`document_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `vendor_documents_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`vendor_id`) ON DELETE CASCADE,
  CONSTRAINT `vendor_documents_ibfk_2` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendor_files` (
  `vendor_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  PRIMARY KEY (`vendor_id`,`file_id`),
  KEY `file_id` (`file_id`),
  CONSTRAINT `vendor_files_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`vendor_id`) ON DELETE CASCADE,
  CONSTRAINT `vendor_files_ibfk_2` FOREIGN KEY (`file_id`) REFERENCES `files` (`file_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendor_templates` (
  `vendor_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `vendor_template_name` varchar(200) NOT NULL,
  `vendor_template_description` varchar(200) DEFAULT NULL,
  `vendor_template_contact_name` varchar(200) DEFAULT NULL,
  `vendor_template_phone_country_code` varchar(10) DEFAULT NULL,
  `vendor_template_phone` varchar(200) DEFAULT NULL,
  `vendor_template_extension` varchar(200) DEFAULT NULL,
  `vendor_template_email` varchar(200) DEFAULT NULL,
  `vendor_template_website` varchar(200) DEFAULT NULL,
  `vendor_template_hours` varchar(200) DEFAULT NULL,
  `vendor_template_sla` varchar(200) DEFAULT NULL,
  `vendor_template_code` varchar(200) DEFAULT NULL,
  `vendor_template_account_number` varchar(200) DEFAULT NULL,
  `vendor_template_notes` text DEFAULT NULL,
  `vendor_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `vendor_template_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `vendor_template_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`vendor_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendors` (
  `vendor_id` int(11) NOT NULL AUTO_INCREMENT,
  `vendor_name` varchar(200) NOT NULL,
  `vendor_description` varchar(200) DEFAULT NULL,
  `vendor_contact_name` varchar(200) DEFAULT NULL,
  `vendor_phone_country_code` varchar(10) DEFAULT NULL,
  `vendor_phone` varchar(200) DEFAULT NULL,
  `vendor_extension` varchar(200) DEFAULT NULL,
  `vendor_email` varchar(200) DEFAULT NULL,
  `vendor_website` varchar(200) DEFAULT NULL,
  `vendor_hours` varchar(200) DEFAULT NULL,
  `vendor_sla` varchar(200) DEFAULT NULL,
  `vendor_code` varchar(200) DEFAULT NULL,
  `vendor_account_number` varchar(200) DEFAULT NULL,
  `vendor_notes` text DEFAULT NULL,
  `vendor_favorite` tinyint(1) NOT NULL DEFAULT 0,
  `vendor_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `vendor_updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `vendor_archived_at` datetime DEFAULT NULL,
  `vendor_accessed_at` datetime DEFAULT NULL,
  `vendor_client_id` int(11) NOT NULL DEFAULT 0,
  `vendor_template_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `webhook_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `webhook_deliveries` (
  `delivery_id` int(11) NOT NULL AUTO_INCREMENT,
  `webhook_id` int(11) NOT NULL,
  `event_type` varchar(150) NOT NULL,
  `http_status` smallint(6) DEFAULT NULL,
  `duration_ms` int(11) NOT NULL DEFAULT 0,
  `attempt_number` tinyint(3) NOT NULL DEFAULT 1,
  `request_payload_json` longtext DEFAULT NULL,
  `response_body_snippet` varchar(1000) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`delivery_id`),
  KEY `idx_webhook_deliveries_webhook` (`webhook_id`,`created_at`),
  KEY `idx_webhook_deliveries_event` (`event_type`,`created_at`),
  KEY `idx_webhook_deliveries_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `webhook_queue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `webhook_queue` (
  `queue_id` int(11) NOT NULL AUTO_INCREMENT,
  `queue_webhook_id` int(11) NOT NULL,
  `queue_event` varchar(100) NOT NULL,
  `queue_payload` longtext NOT NULL,
  `queue_status` enum('pending','delivered','failed') NOT NULL DEFAULT 'pending',
  `queue_attempts` tinyint(3) NOT NULL DEFAULT 0,
  `queue_response_code` smallint(6) DEFAULT NULL,
  `queue_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `queue_next_attempt_at` datetime NOT NULL DEFAULT current_timestamp(),
  `queue_delivered_at` datetime DEFAULT NULL,
  PRIMARY KEY (`queue_id`),
  KEY `queue_status_next` (`queue_status`,`queue_next_attempt_at`),
  KEY `queue_webhook_id` (`queue_webhook_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `webhooks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `webhooks` (
  `webhook_id` int(11) NOT NULL AUTO_INCREMENT,
  `webhook_name` varchar(200) NOT NULL DEFAULT '',
  `webhook_url` varchar(4096) NOT NULL,
  `webhook_secret` varchar(512) NOT NULL DEFAULT '',
  `webhook_destination` varchar(40) NOT NULL DEFAULT '',
  `webhook_format` varchar(24) NOT NULL DEFAULT '',
  `webhook_method` varchar(4) NOT NULL DEFAULT 'POST',
  `webhook_template` text DEFAULT NULL,
  `webhook_auth_mode` varchar(12) NOT NULL DEFAULT 'none',
  `webhook_auth_enc` text DEFAULT NULL,
  `webhook_extra` text DEFAULT NULL,
  `webhook_events` varchar(2000) NOT NULL DEFAULT '',
  `webhook_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `webhook_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`webhook_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workflow_run_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workflow_run_tasks` (
  `run_task_id` int(11) NOT NULL AUTO_INCREMENT,
  `run_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `instructions` text DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `default_owner` varchar(100) DEFAULT NULL,
  `required` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('pending','completed','skipped') NOT NULL DEFAULT 'pending',
  `completed_by` int(11) DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `skip_reason` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`run_task_id`),
  KEY `idx_run_task_run` (`run_id`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workflow_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workflow_runs` (
  `run_id` int(11) NOT NULL AUTO_INCREMENT,
  `workflow_template_id` int(11) DEFAULT NULL,
  `client_id` int(11) DEFAULT NULL,
  `contact_id` int(11) NOT NULL,
  `type` enum('onboarding','offboarding') NOT NULL,
  `status` enum('in_progress','completed_with_exceptions','completed','cancelled') NOT NULL DEFAULT 'in_progress',
  `started_by` int(11) DEFAULT NULL,
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`run_id`),
  KEY `idx_workflow_runs_contact` (`contact_id`),
  KEY `idx_workflow_runs_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workflow_template_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workflow_template_tasks` (
  `template_task_id` int(11) NOT NULL AUTO_INCREMENT,
  `workflow_template_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `instructions` text DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `default_owner` varchar(100) DEFAULT NULL,
  `required` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`template_task_id`),
  KEY `idx_template_task_template` (`workflow_template_id`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workflow_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workflow_templates` (
  `workflow_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `type` enum('onboarding','offboarding') NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`workflow_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `worksheet_template_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `worksheet_template_fields` (
  `field_id` int(11) NOT NULL AUTO_INCREMENT,
  `field_template_id` int(11) NOT NULL,
  `field_name` varchar(200) NOT NULL,
  `field_type` enum('text','textarea','checkbox','select','signature','heading') NOT NULL DEFAULT 'text',
  `field_options` text DEFAULT NULL,
  `field_order` int(11) NOT NULL DEFAULT 0,
  `field_required` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`field_id`),
  KEY `field_template_id` (`field_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `worksheet_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `worksheet_templates` (
  `worksheet_template_id` int(11) NOT NULL AUTO_INCREMENT,
  `worksheet_template_name` varchar(200) NOT NULL,
  `worksheet_template_description` text DEFAULT NULL,
  `worksheet_template_created_by` int(11) NOT NULL DEFAULT 0,
  `worksheet_template_created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `worksheet_template_archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`worksheet_template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
--
-- Seed data (the rows a fresh install needs: default SLA policy and business hours, saved ticket views, RivetCore migration records)
--

INSERT INTO `sla_business_hours` VALUES (1,'Default (Mon-Fri 9-5)','UTC',1);
INSERT INTO `sla_business_hours_periods` VALUES (1,1,1,'09:00:00','17:00:00');
INSERT INTO `sla_business_hours_periods` VALUES (2,1,2,'09:00:00','17:00:00');
INSERT INTO `sla_business_hours_periods` VALUES (3,1,3,'09:00:00','17:00:00');
INSERT INTO `sla_business_hours_periods` VALUES (4,1,4,'09:00:00','17:00:00');
INSERT INTO `sla_business_hours_periods` VALUES (5,1,5,'09:00:00','17:00:00');
INSERT INTO `sla_policies` VALUES (1,'Default SLA Policy',1,'3',NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL);
INSERT INTO `ticket_saved_views` VALUES (1,'Default','fa-list','',0,0,'2026-10-05 02:45:50',NULL);
INSERT INTO `ticket_saved_views` VALUES (2,'On-Site','fa-truck','onsite=1&status=Open',0,1,'2026-10-05 02:45:50',NULL);
INSERT INTO `ticket_saved_views` VALUES (3,'Assigned to me','fa-user','assigned=me&status=Open',0,2,'2026-10-05 02:45:50',NULL);
INSERT INTO `ticket_saved_views` VALUES (4,'All Unresolved','fa-folder-open','status=Open',0,3,'2026-10-05 02:45:50',NULL);
INSERT INTO `ticket_saved_views` VALUES (5,'Remote','fa-headset','onsite=0&status=Open',0,5,'2026-10-05 02:45:50',NULL);
INSERT IGNORE INTO `endpoint_agent_settings` (`id`) VALUES (1);
INSERT INTO `rivet_core_migrations` VALUES ('0001_audit_events','2026-10-05 02:46:31');
INSERT INTO `rivet_core_migrations` VALUES ('0002_integration_jobs','2026-10-05 02:46:31');
INSERT INTO `rivet_core_migrations` VALUES ('0003_mcp_unlinked_identities','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0004_problems_and_changes','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0005_webhook_deliveries','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0006_automation_rules','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0007_workflow_tables','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0008_compliance','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0009_compliance_shared_report','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0010_compliance_subjects','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0011_compliance_responsibilities','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0012_job_heartbeat','2026-10-05 02:46:32');
INSERT INTO `rivet_core_migrations` VALUES ('0013_retention_indexes','2026-10-06 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0014_endpoint_agent_core','2026-10-07 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0015_endpoint_agent_converge','2026-10-07 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0016_rmm_module_switches','2026-10-07 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0017_mcp_identity_binary_collation','2026-10-10 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0018_rmm_inventory_foundation','2026-10-10 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0019_rmm_policies_and_scripts','2026-10-10 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0020_rmm_alerting_maturity','2026-10-10 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0021_rmm_scale_storage','2026-10-11 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0022_rmm_remote_and_logs','2026-10-11 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0023_rmm_mesh_agent','2026-10-11 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0024_rmm_mesh_group_url','2026-10-11 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0025_rmm_msi_templates','2026-10-12 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0026_rmm_mesh_hide','2026-10-14 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0027_rmm_mesh_node_ids','2026-10-14 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0028_rmm_patching','2026-10-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0029_rmm_software_deploy','2026-10-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0030_rmm_change_monitor','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0031_rmm_clock_skew','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0032_rmm_check_set','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0033_rmm_auto_install','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0034_rmm_mesh_after_approval','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0035_rmm_device_type','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0036_rmm_hypervisors','2026-10-20 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0037_rmm_agent_os','2026-10-21 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0038_rmm_config_seq','2026-10-23 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0039_rmm_automation_disabled','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0040_panel_api','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0041_daily_budget','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0042_rmm_data_store','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0043_rmm_store_denormalisation','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0044_rmm_store_switch','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0046_compliance_framework_profiles','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0047_reporting_views','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0048_audit_hash_chain','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0049_rmm_installer_managed_externally','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0050_rmm_client_remote_policy','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0051_rmm_console_sessions','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0052_rmm_mesh_verify','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0053_rmm_mesh_token_exact','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0054_rmm_signed_contracts','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0055_rmm_hardening_repair','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0056_rmm_execution_context','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0057_rmm_exec_suspensions','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0058_rmm_client_remote_provider','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0059_audit_chain_start','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0060_rmm_storage_scan','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0061_reporting_feed_tokens','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0062_document_templates','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0063_todo_items','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0064_vulnerability_scanning','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0065_todo_board','2026-12-16 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0066_security_foundation','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0068_clamav','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0069_config_management','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0070_security_dashboard','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0071_security_wiring','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0072_security_config_jobs','2026-12-17 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0073_wazuh_sync_state','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0074_config_editors','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0075_wazuh_connection_hardening','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0076_clamav_finding_detail','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0077_clamav_apply_attempts','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0078_clamav_apply_claims','2026-12-22 00:00:00');
INSERT INTO `rivet_core_migrations` VALUES ('0084_rmm_schedule_other_rmm','2026-12-23 00:00:00');
INSERT INTO `rmm_patch_rings` VALUES (1,'pilot',0,10,'Try updates first, on a few machines');
INSERT INTO `rmm_patch_rings` VALUES (2,'broad',7,20,'Most machines: a week after the pilot');
INSERT INTO `rmm_patch_rings` VALUES (3,'last',14,30,'Sensitive machines: two weeks after the pilot');

/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;
/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;
