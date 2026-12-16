<?php
function getDbConnection() {
    $GLOBALS['dbConnection'] = $GLOBALS['dbConnection'] ?? null;
    if ($GLOBALS['dbConnection'] === null) {
        $connStr = getenv('NEON_DATABASE_URL')
            ?: "postgresql://neondb_owner:npg_fFKh9ca1pumH@ep-rapid-scene-ajdgnsyd-pooler.c-3.us-east-2.aws.neon.tech/neondb?sslmode=require&channel_binding=require";

        $dbconn = pg_connect($connStr);

        if (!$dbconn) {
            throw new Exception("Database connection failed: " . pg_last_error());
        }

        $GLOBALS['dbConnection'] = $dbconn;
    }
    return $GLOBALS['dbConnection'];
}
?>
