@mod @mod_elang @mod_elang_i18n
Feature: The administration of the version 1 migration speaks the administrator's language
  In order to decide about the version 1 legacy data with confidence
  As an administrator working in English or German
  I need the heading, the activity list and every decommission blocker in my language, with the values filled in

  # #46 DoD2. The expected text is read from the language pack (behat_mod_elang_i18n),
  # so the scenarios check that each page shows the pack of its own language, and
  # never the other one, rather than repeating the wording of a translation.

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | course | name     | idnumber |
      | elang    | C1     | Old elang | elang1  |
    And elang "Old elang" is a version 1 activity in state "pending"
    And the elang test language "de" is installed

  Scenario Outline: The migration page heading, activity label and decommission blockers in <lang>
    Given I log in as "admin"
    When I visit "/mod/elang/admin_migrate_v1.php" in language "<lang>"
    Then the page should be in language "<htmllang>" with direction "ltr"
    And I should see the "<lang>" text of elang string "migratev1_heading" in "#region-main h2"
    And I should see the "<lang>" text of elang string "migratev1_pendingheading"
    And I should see the "<lang>" text of elang string "migratev1_activitylabel" in "#region-main table"
    And I should see the "<lang>" text of elang string "migratev1_decommissionheading"
    And I should see the "<lang>" text of elang string "migratev1_decommissionblockedintro"
    And I should see the "<lang>" text of elang string "decommission_blocker_pending" in "#region-main ul"
    And I should see the "<lang>" text of elang string "migratev1_legacyleft"
    And I should not see the "<other>" text of elang string "migratev1_heading"
    And I should not see the "<other>" text of elang string "decommission_blocker_pending"

    Examples:
      | lang | htmllang | other |
      | en   | en       | de    |
      | de   | de       | en    |
