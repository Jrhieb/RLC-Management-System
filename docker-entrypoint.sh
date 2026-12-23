#!/bin/sh
set -eu

# Bootstrap only the verified staging target when the migration flag is absent.
if [ "${RENDER_EXTERNAL_HOSTNAME:-}" = "rlc-staging-i6sc.onrender.com" ] &&
    [ "${DB_CONNECTION:-}" = "pgsql" ] &&
    [ -z "${DB_URL:-}" ] &&
    [ "${DB_HOST:-}" = "aws-0-ap-northeast-2.pooler.supabase.com" ] &&
    [ "${DB_DATABASE:-}" = "postgres" ] &&
    [ "${DB_USERNAME:-}" = "postgres.kbsabvcjfqzuyjvjltjb" ] &&
    [ "${DB_SEARCH_PATH:-}" = "laravel" ]; then
    PPI_STAGING_MIGRATE="${PPI_STAGING_MIGRATE:-true}"
fi

case "${RENDER_EXTERNAL_HOSTNAME:-}:${RENDER_SERVICE_NAME:-}:${PPI_STAGING_MIGRATE:-}" in
rlc-staging-i6sc.onrender.com:*:true|*:rlc-staging:true|*:rlc-staging-wtnr:true)
    printf '%s\n' 'Applying PPI schema migrations to the configured staging database.'
    php artisan migrate --force --no-interaction --isolated=75 \
        --path=database/migrations/2026_11_21_135051_create_ppi_scorecards_table.php \
        --path=database/migrations/2026_11_21_135109_create_ppi_household_applications_table.php \
        --path=database/migrations/2026_11_21_135124_create_ppi_director_notifications_table.php \
        --path=database/migrations/2026_11_22_111052_add_guardian_delivery_to_ppi_household_applications_table.php \
        --path=database/migrations/2026_11_23_050504_add_ppi_selection_to_beneficiary_applications.php \
        --path=database/migrations/2026_11_23_050636_add_child_screening_limits.php \
        --path=database/migrations/2026_11_23_050742_create_ppi_guardian_notices_table.php \
        --path=database/migrations/2026_11_30_165615_create_beneficiary_profile_photos_table.php \
        --path=database/migrations/2026_12_01_132648_add_privacy_notice_version_to_ppi_household_applications_table.php \
        --path=database/migrations/2026_12_01_135657_add_guardian_consent_to_ppi_household_applications_table.php \
        --path=database/migrations/2026_12_01_135906_create_ppi_guardian_verifications_table.php \
        --path=database/migrations/2026_12_01_140803_add_retention_lifecycle_to_beneficiary_applications_table.php \
        --path=database/migrations/2026_12_01_140912_create_retention_reviews_table.php \
        --path=database/migrations/2026_12_01_141120_create_retention_holds_and_events_tables.php \
        --path=database/migrations/2026_12_01_142936_create_retention_disposal_records.php
    php artisan ppi:import-scorecard database/seeders/philippines-ppi-2018.json --activate --reuse-existing --no-interaction
    ;;
esac

if [ "${RENDER_EXTERNAL_HOSTNAME:-}" = "rlc-staging-i6sc.onrender.com" ]; then
    printf '%s\n' 'Applying attendance sheet and application review migrations to staging.'
    php artisan migrate --force --no-interaction --isolated=75 \
        --path=database/migrations/2026_12_11_153205_add_attendance_sheets.php \
        --path=database/migrations/2026_12_13_124431_add_caseworker_review_status_to_beneficiary_applications_table.php \
        --path=database/migrations/2026_12_14_075424_add_attendance_check_in_paused_to_program_activities_table.php \
        --path=database/migrations/2026_12_18_081749_add_schedule_fields_to_program_activities_table.php \
        --path=database/migrations/2026_12_19_140000_add_workflow_status_to_program_activities.php \
        --path=database/migrations/2026_12_21_034822_add_wla_session_date_to_program_activities_table.php \
        --path=database/migrations/2026_12_23_090000_number_ppi_application_references.php \
        --path=database/migrations/2026_12_23_140000_add_source_and_daily_key_to_assistance_transactions.php
fi

php artisan optimize --no-interaction
exec frankenphp run --config /etc/frankenphp/Caddyfile
