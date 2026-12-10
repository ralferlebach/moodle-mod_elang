@mod @mod_elang @mod_elang_cli
Feature: The version 1 command line scripts report, refuse and record exactly what the administrator confirmed
  In order to migrate and retire version 1 data from a shell
  As an administrator
  I need cli/migrate_v1.php and cli/decommission_v1.php to show the same state as the migration page, refuse wrong options and record nothing I did not confirm

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang1   |

  Scenario: Both scripts explain their options and refuse unknown or conflicting ones
    When I run the elang command line script "migrate_v1.php" with "--help"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "Migrate the version 1 activities of mod_elang to version 2."
    When I run the elang command line script "migrate_v1.php" with ""
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "--dry-run"
    When I run the elang command line script "migrate_v1.php" with "--execute --colour"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "--colour"
    And 0 elang version 1 migration tasks should be queued
    When I run the elang command line script "decommission_v1.php" with "-h"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "Remove the version 1 legacy data of mod_elang."
    When I run the elang command line script "decommission_v1.php" with "--check --approve"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "--revoke"
    When I run the elang command line script "decommission_v1.php" with "--approve --force"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "--force"

  Scenario: Without version 1 data there is nothing to migrate, retire or withdraw
    Given the elang version 1 legacy structures do not exist
    When I run the elang command line script "migrate_v1.php" with "--dry-run"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "No version 1 legacy tables were found on this site."
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "No version 1 legacy tables were found on this site."
    When I run the elang command line script "decommission_v1.php" with "--revoke"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "No approval was recorded."

  Scenario: A dry run lists the pending activities with their parse problems and writes nothing
    Given elang "Old elang" is a version 1 activity in state "pending"
    And elang "Old elang" has a version 1 subtitle that cannot be parsed
    When I run the elang command line script "migrate_v1.php" with "--dry-run"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "Version 1 activities waiting to be migrated: 1"
    And the elang command line output should contain "Old elang"
    And the elang command line output should contain "(number 1):"
    And the elang command line output should contain "Dry run only, nothing was written."
    And 0 elang version 1 migration tasks should be queued
    And elang "Old elang" should be in version 1 state "pending"

  Scenario: Executing the migration asks first and queues it only after yes
    Given elang "Old elang" is a version 1 activity in state "pending"
    When I run the elang command line script "migrate_v1.php" with "--execute --blocksize=0 --yes"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "--blocksize must be a positive integer."
    And 0 elang version 1 migration tasks should be queued
    When I run the elang command line script "migrate_v1.php" with "--execute" answering "no"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "Aborted, nothing was queued."
    And 0 elang version 1 migration tasks should be queued
    When I run the elang command line script "migrate_v1.php" with "--execute --blocksize=5" answering "yes"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "The migration task has been queued."
    And 1 elang version 1 migration task should be queued
    When I run the elang command line script "migrate_v1.php" with "--execute --yes"
    Then the elang command line script should exit with status 0
    And 2 elang version 1 migration tasks should be queued
    And elang "Old elang" should be in version 1 state "pending"

  Scenario: Migrated activities leave nothing to migrate, and retiring stays blocked until they are approved
    Given elang "Old elang" is a version 1 activity in state "migrated"
    When I run the elang command line script "migrate_v1.php" with "--execute --yes"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "No version 1 activities are waiting to be migrated."
    And 0 elang version 1 migration tasks should be queued
    When I run the elang command line script "decommission_v1.php" with "--approve --yes"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "Version 1 legacy structures on this site: elang_cues"
    And the elang command line output should contain "Removing the version 1 legacy data is blocked:"
    And the elang command line output should contain "  - "
    And removing the version 1 legacy data should not be approved

  Scenario: Retiring is approved only after confirmation and can be withdrawn while nothing is removed
    Given elang "Old elang" is a version 1 activity in state "approved"
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "Every version 1 activity has been migrated and approved."
    And the elang command line output should contain "Check only, nothing was recorded."
    And removing the version 1 legacy data should not be approved
    When I run the elang command line script "decommission_v1.php" with "--approve" answering "no"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "Aborted, nothing was recorded."
    And removing the version 1 legacy data should not be approved
    When I run the elang command line script "decommission_v1.php" with "--approve" answering "yes"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "The removal of the version 1 legacy data has been approved."
    And removing the version 1 legacy data should be approved
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "Removal approved on"
    When I run the elang command line script "decommission_v1.php" with "--revoke"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "The approval to remove the version 1 legacy data has been withdrawn."
    And removing the version 1 legacy data should not be approved
    When I run the elang command line script "decommission_v1.php" with "--approve --yes"
    Then the elang command line script should exit with status 0
    And removing the version 1 legacy data should be approved

  Scenario: A changed legacy data set makes the approval stale, and a removal under way cannot be withdrawn
    Given elang "Old elang" is a version 1 activity in state "approved"
    And I run the elang command line script "decommission_v1.php" with "--approve --yes"
    And a version 1 legacy row of a deleted elang activity is added
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "but the set of version 1 activities has changed since"
    And the elang command line output should contain "Legacy rows of activities that no longer exist (removed with their tables): 1"
    Given the following config values are set as admin:
      | v1decommissionprogress | ["elang_check"] | mod_elang |
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line output should contain "Already removed by an interrupted upgrade: elang_check"
    Given the following config values are set as admin:
      | v1decommissionintent | {"step":"elang_users"} | mod_elang |
    When I run the elang command line script "decommission_v1.php" with "--check"
    Then the elang command line output should contain "An upgrade stopped while removing elang_users"
    When I run the elang command line script "decommission_v1.php" with "--revoke"
    Then the elang command line script should exit with status 0
    And the elang command line output should contain "No approval was recorded."
    And removing the version 1 legacy data should be approved

  Scenario: Approving needs a site administrator to record the decision against
    Given elang "Old elang" is a version 1 activity in state "approved"
    And the following config values are set as admin:
      | siteadmins | 999999 |
    When I run the elang command line script "decommission_v1.php" with "--approve --yes"
    Then the elang command line script should exit with status 1
    And the elang command line output should contain "No site administrator account was found."
    And removing the version 1 legacy data should not be approved
