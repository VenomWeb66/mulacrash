<?php
require_once 'config.php';

// Check if the class already exists before declaring it
if (!class_exists('Database')) {
    class Database {
        private static $instance = null;
        private $connection;
        private static $pdoInstance = null;
        
        private function __construct() {
            $this->connection = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            
            if ($this->connection->connect_error) {
                die("Connection failed: " . $this->connection->connect_error);
            }
            
            $this->connection->set_charset("utf8mb4");
        }
        
        public static function getInstance() {
            if (self::$instance == null) {
                self::$instance = new Database();
            }
            return self::$instance;
        }
        
        public function getConnection() {
            return $this->connection;
        }
        
        public function query($sql) {
            return $this->connection->query($sql);
        }
        
        public function prepare($sql) {
            return $this->connection->prepare($sql);
        }
        
        public function escape($string) {
            return $this->connection->real_escape_string($string);
        }
        
        public function lastInsertId() {
            return $this->connection->insert_id;
        }
        
        public function error() {
            return $this->connection->error;
        }
        
        public function fetchAll($result) {
            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            return $data;
        }
        
        // Static method to get PDO connection (for compatibility)
        public static function getPDO() {
            if (self::$pdoInstance === null) {
                try {
                    self::$pdoInstance = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME, DB_USER, DB_PASS);
                    self::$pdoInstance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                } catch (PDOException $e) {
                    die("Connection failed: " . $e->getMessage());
                }
            }
            return self::$pdoInstance;
        }
    }
}

// For backward compatibility - only define $pdo if not already defined
if (!isset($pdo)) {
    $pdo = Database::getPDO();
}
?>