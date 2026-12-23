@mod @mod_elang @mod_elang_migration_page
Feature: The version 1 migration page shows every state of the migration and asks before it records anything
  In order to migrate and retire version 1 data in the browser
  As an administrator
  I need the migration page to list what is pending, confirm before queueing or approving, and show stale, failed and interrupted states as such

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | course | name      | idnumber |
      | elang    | C1     | Old elang | elang1   |

  Scenario: A pending activity is listed with its parse problems and migrated only after confirmation
    Given elang "Old elang" is a version 1 activity in state "pending"
    And elang "Old elang" has a version 1 subtitle that cannot be parsed
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then I should see "Not yet migrated"
    And "Old elang (id" "table_row" should exist
    And I should see "Subtitles that could not be parsed: 1"
    And I should see "No migrated activities are waiting for review."
    When I press "Migrate these activities"
    Then I should see "This will queue a background task that writes new version 2 data for every activity listed above."
    And 0 elang version 1 migration tasks should be queued
    When I press "Continue"
    Then I should see "The migration task has been queued."
    And 1 elang version 1 migration task should be queued
    And elang "Old elang" should be in version 1 state "pending"

  Scenario: A pending activity without problems says so
    Given elang "Old elang" is a version 1 activity in state "pending"
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then "None" "text" should exist in the "Old elang (id" "table_row"
    And I should see "Removing the version 1 legacy data is blocked until:"

  Scenario: A review that cannot be computed is reported for that activity, and the page still renders
    Given elang "Old elang" is a version 1 activity in state "verified"
    And the migrated version of elang "Old elang" is no longer referenced
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then I should see "Could not verify this activity:"
    And I should see "has not been migrated"
    And "Approve this migration" "button" should not exist
    And I should see "Remove version 1 legacy data"

  Scenario: Removing the legacy data is approved after confirmation and can be withdrawn on the page
    Given elang "Old elang" is a version 1 activity in state "approved"
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then I should see "Every version 1 activity has been migrated and approved."
    When I press "Approve removing the version 1 legacy data"
    Then I should see "Approve removing the version 1 legacy tables and elang.options?"
    And removing the version 1 legacy data should not be approved
    When I press "Continue"
    Then I should see "The removal of the version 1 legacy data has been approved."
    And I should see "Removal approved on"
    And removing the version 1 legacy data should be approved
    When I press "Withdraw the approval"
    Then I should see "The approval to remove the version 1 legacy data has been withdrawn."
    And "Approve removing the version 1 legacy data" "button" should exist
    And removing the version 1 legacy data should not be approved

  Scenario: An approval for a changed legacy data set is shown as stale, and a removal under way cannot be withdrawn
    Given elang "Old elang" is a version 1 activity in state "approved"
    And I log in as "admin"
    And I am on the elang version 1 migration page
    And I press "Approve removing the version 1 legacy data"
    And I press "Continue"
    And a version 1 legacy row of a deleted elang activity is added
    When I am on the elang version 1 migration page
    Then I should see "but the set of version 1 activities has changed since"
    And "Withdraw the approval" "button" should exist
    Given the following config values are set as admin:
      | v1decommissionprogress | ["elang_check"] | mod_elang |
    When I am on the elang version 1 migration page
    Then I should see "Already removed by an interrupted upgrade:"
    And I should see "elang_check"
    And "Withdraw the approval" "button" should not exist
    Given the following config values are set as admin:
      | v1decommissionprogress |                        | mod_elang |
      | v1decommissionintent   | {"step":"elang_users"} | mod_elang |
    When I am on the elang version 1 migration page
    Then I should see "An upgrade stopped while removing"
    And I should see "elang_users"
    And I should not see "Already removed by an interrupted upgrade:"
    And "Withdraw the approval" "button" should not exist

  Scenario: Without legacy data the page says there is nothing to do, or when the data was removed
    Given the elang version 1 legacy structures do not exist
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then I should see "No version 1 legacy tables were found on this site. There is nothing to migrate."
    And "Migrate these activities" "button" should not exist
    Given the following config values are set as admin:
      | v1decommissioned | 1767225600 | mod_elang |
    When I am on the elang version 1 migration page
    Then I should see "The version 1 legacy data was removed on"
    And I should not see "No version 1 legacy tables were found on this site."

  Scenario: A review whose source changed after the verification must be verified again
    Given elang "Old elang" is a version 1 activity in state "verified"
    And a version 1 legacy row of elang "Old elang" is added
    And I log in as "admin"
    When I am on the elang version 1 migration page
    Then I should see "The migration has changed since its last verification. Verify it again before approving."
    And "Approve this migration" "button" should not exist
    When I press "Verify"
    Then I should see "has been verified. Review the result below."
    And elang "Old elang" should be in version 1 state "verified"
    And I should not see "The migration has changed since its last verification."
