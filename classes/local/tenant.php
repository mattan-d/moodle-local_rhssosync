<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_rhssosync\local;

/**
 * Resolves the tenant scope for the current request.
 *
 * When local_multitenancy is installed, each tenant gets its own scope so that
 * group selection, managed users and reports are never shared between tenants.
 * Standalone sites and the multitenancy parent site use the default scope.
 *
 * @package    local_rhssosync
 * @copyright  2026 local_rhssosync contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tenant {
    /** @var string Scope used by standalone sites and the parent site. */
    const DEFAULT_SCOPE = 'default';

    /** @var string Prefix for tenant scopes. */
    const PREFIX = 'tenant:';

    /** @var string|null Override used by unit tests. */
    protected static $override = null;

    /**
     * Shortcode of the tenant applied to this request, or empty.
     *
     * Only the tenant that the multitenancy bootstrap actually applied is used.
     * The browser cookie alone is not trusted, because some requests stay on
     * the parent site even when that cookie is present.
     *
     * @return string
     */
    public static function shortcode() {
        global $CFG;

        if (defined('LOCAL_MULTITENANCY_ACTIVE_TENANT')) {
            $code = (string) LOCAL_MULTITENANCY_ACTIVE_TENANT;
            return preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $code) ? $code : '';
        }

        // Older local_multitenancy versions only mark the tenant via the session cookie name.
        if (defined('LOCAL_MULTITENANCY_PARENT_DATAROOT') && !empty($CFG->sessioncookie)
                && preg_match('/^MT_([a-zA-Z0-9_-]{1,64})$/', (string) $CFG->sessioncookie, $m)) {
            return $m[1];
        }

        return '';
    }

    /**
     * Scope key stored in the tenant column.
     *
     * @return string
     */
    public static function current() {
        if (self::$override !== null) {
            return self::$override;
        }
        $code = self::shortcode();
        return $code === '' ? self::DEFAULT_SCOPE : self::PREFIX . $code;
    }

    /**
     * Whether this request runs inside a tenant.
     *
     * @return bool
     */
    public static function is_tenant() {
        return self::current() !== self::DEFAULT_SCOPE;
    }

    /**
     * Force a scope (unit tests only). Pass null to clear.
     *
     * @param string|null $scope
     * @return void
     */
    public static function set_override($scope) {
        self::$override = $scope === null ? null : (string) $scope;
    }

    /**
     * Add the current scope to a set of DB conditions.
     *
     * @param array $conditions
     * @return array
     */
    public static function scope(array $conditions = []) {
        $conditions['tenant'] = self::current();
        return $conditions;
    }
}
