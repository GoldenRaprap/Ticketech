<h1>Ticketech Operations Report</h1>
<p>Database: {{ $health['database']['healthy'] ? 'Healthy' : 'Needs attention' }}</p>
<p>Pending migrations: {{ $health['database']['pending_migrations'] }}</p>
<p>Pending queue jobs: {{ $health['queue']['pending'] }}</p>
<p>Failed queue jobs: {{ $health['queue']['failed'] }}</p>
<p>Recent application errors: {{ $health['log']['recent_errors'] }}</p>
<p>Failed logins in the last 24 hours: {{ $health['security']['failed_logins_24h'] }}</p>
<p>Security changes in the last 24 hours: {{ $health['security']['security_changes_24h'] }}</p>
