<?php
// config/database.php - FINAL VERSION
// Removed ip_address, user_agent, complaint_office (redundant)

error_reporting(E_ALL);
ini_set('display_errors', 1);

function getDBConnection() {
    static $pdo = null;
    
    if ($pdo !== null) {
        return $pdo;
    }
    
    $host = 'localhost';
    $port = '5432';
    $dbname = 'feedback-system';
    $user = 'postgres';
    $password = 'kinsonbusis';
    
    try {
        $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
        
        $pdo->exec("SET TIME ZONE 'Asia/Manila'");
        
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        die("Database connection failed. Please check your configuration.");
    }
}

function ensureAllTablesExist() {
    try {
        $pdo = getDBConnection();
        
        // ============================================
        // 1. OFFICES TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS offices (
            id SERIAL PRIMARY KEY,
            office_name VARCHAR(100) NOT NULL UNIQUE,
            office_code VARCHAR(20),
            office_type VARCHAR(50),
            description TEXT,
            display_order INTEGER DEFAULT 0,
            is_active BOOLEAN DEFAULT true,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM offices");
        if ($stmt->fetchColumn() == 0) {
            $default_offices = [
                ['Harpooner Office', 'HAR', 'Academic', 1],
                ['SDS Office', 'SDS', 'Administrative', 2],
                ['HR Office', 'HR', 'Administrative', 3],
                ['Registrar Office', 'REG', 'Administrative', 4],
                ['Extension Office', 'EXT', 'Administrative', 5],
                ['LRC Office', 'LRC', 'Academic', 6],
                ['Research Office', 'RES', 'Academic', 7],
                ['SAdS Office', 'SADS', 'Student Services', 8],
                ['CSO Office', 'CSO', 'Student Services', 9],
                ['Cashier Office', 'CASH', 'Administrative', 10],
                ['Admission Office', 'ADM', 'Administrative', 11],
                ['CTE Office', 'CTE', 'Academic', 12],
                ['CBM Office', 'CBM', 'Academic', 13],
                ['Payroll Office', 'PAY', 'Administrative', 14],
                ['QA Office', 'QA', 'Administrative', 15],
                ['MIS Office', 'MIS', 'Technical', 16],
                ['Supply Office', 'SUP', 'Administrative', 17],
                ['Procurement Office', 'PRO', 'Administrative', 18],
                ['Culture & Arts Office', 'CULT', 'Academic', 19],
                ['Alumni Relations Office', 'ALUM', 'Administrative', 20]
            ];
            
            $insert_stmt = $pdo->prepare("INSERT INTO offices (office_name, office_code, office_type, display_order) VALUES (?, ?, ?, ?)");
            foreach ($default_offices as $office) {
                $insert_stmt->execute($office);
            }
        }
        
        // ============================================
        // 2. FEEDBACK TABLE (with merged columns, no ip_address/user_agent, no complaint_office)
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS feedback (
            id SERIAL PRIMARY KEY,
            user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
            feedback_type VARCHAR(50) NOT NULL CHECK (feedback_type IN ('satisfaction', 'complaint')),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            is_anonymous BOOLEAN DEFAULT false,
            status VARCHAR(50) DEFAULT 'pending',
            
            -- Merged from satisfaction_details
            date_of_visit DATE,
            services_availed TEXT,
            served_by VARCHAR(100),
            client_type VARCHAR(50),
            sex VARCHAR(10),
            region_of_residence VARCHAR(100),
            unit_office VARCHAR(100),
            
            -- Merged from complaint_details (removed complaint_office, kept place_of_incident)
            complaint_person VARCHAR(100),
            age INTEGER,
            address TEXT,
            civil_status VARCHAR(50),
            contact_details VARCHAR(100),
            complainant_name VARCHAR(100),
            place_of_incident VARCHAR(200),
            date_of_incident DATE,
            time_of_incident TIME,
            
            -- Shared office reference
            office_id INTEGER REFERENCES offices(id) ON DELETE SET NULL
        )");
        
        // Indexes
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_user_id ON feedback(user_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_type ON feedback(feedback_type)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_created_at ON feedback(created_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_status ON feedback(status)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_office_id ON feedback(office_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_unit_office ON feedback(unit_office)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_date_of_visit ON feedback(date_of_visit)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_place_of_incident ON feedback(place_of_incident)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_feedback_date_of_incident ON feedback(date_of_incident)");
        
        // ============================================
        // 3. SATISFACTION_DETAILS TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS satisfaction_details (
            id SERIAL PRIMARY KEY,
            feedback_id INTEGER REFERENCES feedback(id) ON DELETE CASCADE UNIQUE,
            responsiveness INTEGER CHECK (responsiveness BETWEEN 0 AND 5),
            reliability INTEGER CHECK (reliability BETWEEN 0 AND 5),
            access_facilities INTEGER CHECK (access_facilities BETWEEN 0 AND 5),
            communication INTEGER CHECK (communication BETWEEN 0 AND 5),
            costs INTEGER CHECK (costs BETWEEN 0 AND 5),
            integrity INTEGER CHECK (integrity BETWEEN 0 AND 5),
            assurance INTEGER CHECK (assurance BETWEEN 0 AND 5),
            outcome INTEGER CHECK (outcome BETWEEN 0 AND 5),
            cc1 INTEGER CHECK (cc1 BETWEEN 1 AND 4),
            cc2 INTEGER CHECK (cc2 BETWEEN 1 AND 5),
            cc3 INTEGER CHECK (cc3 BETWEEN 1 AND 4),
            commendations TEXT,
            suggestions TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_satisfaction_details_feedback_id ON satisfaction_details(feedback_id)");
        
        // ============================================
        // 4. COMPLAINT_DETAILS TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS complaint_details (
            id SERIAL PRIMARY KEY,
            feedback_id INTEGER REFERENCES feedback(id) ON DELETE CASCADE UNIQUE,
            act_complained TEXT NOT NULL,
            narrative_report TEXT NOT NULL,
            expected_outcome TEXT NOT NULL,
            proof_evidence TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_complaint_details_feedback_id ON complaint_details(feedback_id)");
        
        // ============================================
        // 5. SUBMITTED_REPORTS TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS submitted_reports (
            id SERIAL PRIMARY KEY,
            report_title VARCHAR(255) NOT NULL,
            report_office_id INTEGER REFERENCES offices(id) ON DELETE SET NULL,
            report_month INTEGER NOT NULL,
            report_year INTEGER NOT NULL,
            report_notes TEXT,
            report_type VARCHAR(50) DEFAULT 'csf_summary',
            submitted_by INTEGER REFERENCES users(id) ON DELETE CASCADE,
            status VARCHAR(50) DEFAULT 'pending',
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            approved_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            approved_at TIMESTAMP,
            approval_remarks TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_submitted_reports_submitted_by ON submitted_reports(submitted_by)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_submitted_reports_report_office_id ON submitted_reports(report_office_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_submitted_reports_status ON submitted_reports(status)");
        
        // ============================================
        // 6. NOTIFICATIONS TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id SERIAL PRIMARY KEY,
            user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            link VARCHAR(255),
            is_read BOOLEAN DEFAULT false,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_id ON notifications(user_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_is_read ON notifications(is_read)");
        
        // ============================================
        // 7. ACTIVITY_LOG TABLE
        // ============================================
        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
            id SERIAL PRIMARY KEY,
            user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
            action VARCHAR(100) NOT NULL,
            details TEXT,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_activity_log_user_id ON activity_log(user_id)");
        
        error_log("All tables created/verified successfully!");
        
    } catch (PDOException $e) {
        error_log("Error ensuring tables: " . $e->getMessage());
        echo "Error creating tables: " . $e->getMessage();
    }
}

// ============================================
// OFFICE HELPER FUNCTIONS
// ============================================

function getAllOfficesList() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("SELECT id, office_name, office_code, office_type, is_active FROM offices WHERE is_active = true ORDER BY display_order ASC, office_name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting offices list: " . $e->getMessage());
        return [];
    }
}

function getOfficeNameById($office_id) {
    if (!$office_id) return '';
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT office_name FROM offices WHERE id = ? AND is_active = true");
        $stmt->execute([$office_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['office_name'] : '';
    } catch (Exception $e) {
        error_log("Error getting office name: " . $e->getMessage());
        return '';
    }
}

function getOfficeById($office_id) {
    if (!$office_id) return null;
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT * FROM offices WHERE id = ? AND is_active = true");
        $stmt->execute([$office_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting office by ID: " . $e->getMessage());
        return null;
    }
}

function getOfficeIdByName($office_name) {
    if (!$office_name) return null;
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name ILIKE ? AND is_active = true LIMIT 1");
        $stmt->execute([$office_name]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (int)$result['id'] : null;
    } catch (Exception $e) {
        error_log("Error getting office ID: " . $e->getMessage());
        return null;
    }
}

function getAllOffices() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("SELECT office_name FROM offices WHERE is_active = true ORDER BY display_order ASC, office_name ASC");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        error_log("Error getting offices: " . $e->getMessage());
        return [
            'Harpooner Office', 'SDS Office', 'HR Office', 'Registrar Office',
            'Extension Office', 'LRC Office', 'Research Office', 'SAdS Office',
            'CSO Office', 'Cashier Office', 'Admission Office', 'CTE Office',
            'CBM Office', 'Payroll Office', 'QA Office', 'MIS Office',
            'Supply Office', 'Procurement Office', 'Culture & Arts Office',
            'Alumni Relations Office'
        ];
    }
}

// ============================================
// INITIALIZATION
// ============================================

ensureAllTablesExist();