#!/usr/bin/env python3
"""
BlackNET v2 Database Migration Manager
Handles PostgreSQL schema migrations with proper versioning and rollback support.
"""

import os
import sys
import json
import psycopg2
import psycopg2.extras
from datetime import datetime
from pathlib import Path
from typing import List, Dict, Optional
import logging

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(name)s - %(levelname)s - %(message)s',
    handlers=[
        logging.FileHandler('database_migration.log'),
        logging.StreamHandler(sys.stdout)
    ]
)
logger = logging.getLogger(__name__)

class MigrationManager:
    """Database migration manager for BlackNET v2"""

    def __init__(self, db_config: Dict):
        self.db_config = db_config
        self.migrations_dir = Path(__file__).parent / "migrations"
        self.migrations_dir.mkdir(exist_ok=True)

        # Create migrations table if it doesn't exist
        self._ensure_migration_table()

    def _get_connection(self):
        """Get database connection"""
        return psycopg2.connect(**self.db_config)

    def _ensure_migration_table(self):
        """Ensure migration tracking table exists"""
        create_table_sql = """
        CREATE TABLE IF NOT EXISTS schema_migrations (
            id SERIAL PRIMARY KEY,
            version VARCHAR(255) UNIQUE NOT NULL,
            name VARCHAR(255) NOT NULL,
            applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            checksum VARCHAR(64) NOT NULL,
            rollback_sql TEXT
        );

        CREATE INDEX IF NOT EXISTS idx_migrations_version ON schema_migrations(version);
        CREATE INDEX IF NOT EXISTS idx_migrations_applied_at ON schema_migrations(applied_at);
        """

        try:
            with self._get_connection() as conn:
                with conn.cursor() as cursor:
                    cursor.execute(create_table_sql)
                conn.commit()
                logger.info("Migration tracking table initialized")
        except Exception as e:
            logger.error(f"Failed to initialize migration table: {e}")
            raise

    def create_migration(self, name: str, description: str = "") -> str:
        """Create a new migration file"""
        timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
        version = f"{timestamp}_{name.lower().replace(' ', '_')}"

        migration_content = f'''-- Migration: {name}
-- Version: {version}
-- Description: {description}
-- Created: {datetime.now().isoformat()}

BEGIN;

-- Migration SQL goes here
-- Example:
-- CREATE TABLE example_table (
--     id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
--     name VARCHAR(255) NOT NULL,
--     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
-- );

-- INSERT INTO example_table (name) VALUES ('example');

COMMIT;
'''

        rollback_content = f'''-- Rollback for: {name}
-- Version: {version}

BEGIN;

-- Rollback SQL goes here
-- Example:
-- DROP TABLE IF EXISTS example_table;

COMMIT;
'''

        # Create migration file
        migration_file = self.migrations_dir / f"{version}_up.sql"
        with open(migration_file, 'w') as f:
            f.write(migration_content)

        # Create rollback file
        rollback_file = self.migrations_dir / f"{version}_down.sql"
        with open(rollback_file, 'w') as f:
            f.write(rollback_content)

        logger.info(f"Created migration: {version}")
        return version

    def get_applied_migrations(self) -> List[Dict]:
        """Get list of applied migrations"""
        try:
            with self._get_connection() as conn:
                with conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cursor:
                    cursor.execute("""
                        SELECT version, name, applied_at, checksum
                        FROM schema_migrations
                        ORDER BY applied_at ASC
                    """)
                    return cursor.fetchall()
        except Exception as e:
            logger.error(f"Failed to get applied migrations: {e}")
            return []

    def get_pending_migrations(self) -> List[Path]:
        """Get list of pending migration files"""
        applied_versions = {m['version'] for m in self.get_applied_migrations()}

        pending = []
        for migration_file in sorted(self.migrations_dir.glob("*_up.sql")):
            version = migration_file.stem.replace('_up', '')
            if version not in applied_versions:
                pending.append(migration_file)

        return pending

    def calculate_checksum(self, file_path: Path) -> str:
        """Calculate checksum for migration file"""
        import hashlib

        with open(file_path, 'rb') as f:
            content = f.read()

        return hashlib.sha256(content).hexdigest()

    def apply_migration(self, migration_file: Path):
        """Apply a single migration"""
        version = migration_file.stem.replace('_up', '')
        rollback_file = migration_file.parent / f"{version}_down.sql"

        if not rollback_file.exists():
            raise ValueError(f"Rollback file not found: {rollback_file}")

        # Read migration content
        with open(migration_file, 'r') as f:
            migration_sql = f.read()

        with open(rollback_file, 'r') as f:
            rollback_sql = f.read()

        checksum = self.calculate_checksum(migration_file)

        # Extract migration name from comments
        name = "Unknown"
        for line in migration_sql.split('\n'):
            if line.strip().startswith('-- Migration:'):
                name = line.replace('-- Migration:', '').strip()
                break

        try:
            with self._get_connection() as conn:
                with conn.cursor() as cursor:
                    # Execute migration
                    cursor.execute(migration_sql)

                    # Record migration
                    cursor.execute("""
                        INSERT INTO schema_migrations (version, name, checksum, rollback_sql)
                        VALUES (%s, %s, %s, %s)
                    """, (version, name, checksum, rollback_sql))

                conn.commit()
                logger.info(f"Applied migration: {version} - {name}")

        except Exception as e:
            logger.error(f"Failed to apply migration {version}: {e}")
            raise

    def rollback_migration(self, version: str):
        """Rollback a specific migration"""
        try:
            with self._get_connection() as conn:
                with conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cursor:
                    # Get migration info
                    cursor.execute("""
                        SELECT rollback_sql FROM schema_migrations
                        WHERE version = %s
                    """, (version,))

                    migration = cursor.fetchone()
                    if not migration:
                        raise ValueError(f"Migration not found: {version}")

                    # Execute rollback
                    cursor.execute(migration['rollback_sql'])

                    # Remove migration record
                    cursor.execute("DELETE FROM schema_migrations WHERE version = %s", (version,))

                conn.commit()
                logger.info(f"Rolled back migration: {version}")

        except Exception as e:
            logger.error(f"Failed to rollback migration {version}: {e}")
            raise

    def migrate(self, target_version: Optional[str] = None):
        """Apply all pending migrations or up to target version"""
        pending = self.get_pending_migrations()

        if not pending:
            logger.info("No pending migrations")
            return

        applied_count = 0
        for migration_file in pending:
            version = migration_file.stem.replace('_up', '')

            if target_version and version > target_version:
                break

            try:
                self.apply_migration(migration_file)
                applied_count += 1
            except Exception as e:
                logger.error(f"Migration failed at {version}: {e}")
                break

        logger.info(f"Applied {applied_count} migrations")

    def rollback(self, target_version: str):
        """Rollback to target version"""
        applied = self.get_applied_migrations()

        if not applied:
            logger.info("No applied migrations to rollback")
            return

        rolled_back_count = 0
        for migration in reversed(applied):
            if migration['version'] <= target_version:
                break

            try:
                self.rollback_migration(migration['version'])
                rolled_back_count += 1
            except Exception as e:
                logger.error(f"Rollback failed at {migration['version']}: {e}")
                break

        logger.info(f"Rolled back {rolled_back_count} migrations")

    def status(self):
        """Show migration status"""
        applied = self.get_applied_migrations()
        pending = self.get_pending_migrations()

        print("Migration Status")
        print("=" * 50)

        if applied:
            print(f"\nApplied Migrations ({len(applied)}):")
            for migration in applied:
                print(f"  ✓ {migration['version']} - {migration['name']} ({migration['applied_at']})")
        else:
            print("\nNo applied migrations")

        if pending:
            print(f"\nPending Migrations ({len(pending)}):")
            for migration_file in pending:
                version = migration_file.stem.replace('_up', '')
                print(f"  ○ {version}")
        else:
            print("\nNo pending migrations")

def main():
    """CLI interface for migration manager"""
    import argparse

    parser = argparse.ArgumentParser(description='BlackNET v2 Database Migration Manager')
    parser.add_argument('--host', default='localhost', help='Database host')
    parser.add_argument('--port', type=int, default=5432, help='Database port')
    parser.add_argument('--database', default='blacknet', help='Database name')
    parser.add_argument('--user', default='blacknet', help='Database user')
    parser.add_argument('--password', help='Database password')

    subparsers = parser.add_subparsers(dest='command', help='Available commands')

    # Create migration command
    create_parser = subparsers.add_parser('create', help='Create new migration')
    create_parser.add_argument('name', help='Migration name')
    create_parser.add_argument('--description', help='Migration description')

    # Migrate command
    migrate_parser = subparsers.add_parser('migrate', help='Apply pending migrations')
    migrate_parser.add_argument('--target', help='Target version to migrate to')

    # Rollback command
    rollback_parser = subparsers.add_parser('rollback', help='Rollback migrations')
    rollback_parser.add_argument('target', help='Target version to rollback to')

    # Status command
    subparsers.add_parser('status', help='Show migration status')

    args = parser.parse_args()

    if not args.command:
        parser.print_help()
        return

    # Database configuration
    db_config = {
        'host': args.host,
        'port': args.port,
        'database': args.database,
        'user': args.user,
        'password': args.password or os.getenv('DB_PASSWORD', '')
    }

    manager = MigrationManager(db_config)

    try:
        if args.command == 'create':
            version = manager.create_migration(args.name, args.description or "")
            print(f"Created migration: {version}")

        elif args.command == 'migrate':
            manager.migrate(args.target)

        elif args.command == 'rollback':
            manager.rollback(args.target)

        elif args.command == 'status':
            manager.status()

    except Exception as e:
        logger.error(f"Command failed: {e}")
        sys.exit(1)

if __name__ == "__main__":
    main()