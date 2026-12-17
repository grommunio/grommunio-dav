grommunio-dav 1.10 (2026-12-17)
===============================

Fixes:

* Public calendars, task lists, notes and address books were empty in clients
  that synchronize them with sync-collection, e.g. Thunderbird: their changes
  could not be exported, and the failed export was answered as an empty
  collection with a new sync token. Their changes are exported now, and
  failed exports are reported to the client.
* Invitations and cancellations of meetings organized in CalDAV clients were
  sent to each attendee separately with all other attendees removed, so
  every participant only saw the organizer and themselves. They are now sent
  once to all attendees.
* Meetings saved by CalDAV clients did not tell whether they were the
  organizer's or an attendee's copy. They are now marked as organized or
  received in grommunio-web and Outlook, an attendee's copy with the
  owner's response, and a response given there is shown to CalDAV clients.
  This needs gromox 3.13 or newer.
* An event uploaded under a new name with the UID of an event already in the
  calendar was stored a second time; it is now refused with
  CALDAV:no-uid-conflict naming the existing event
* Calendar objects carried METHOD:PUBLISH, which RFC 4791 does not allow and
  strict clients rejected. It is left out now; clients replace a cached
  object once the item changes next.

Enhancements:

* Public calendars and the calendars of other users whose store, calendar or
  tasks are opened in grommunio-web are offered as further calendar homes of
  the user (calendar-home-set), so clients find them. Entering
  /dav/calendars/public/ as URL lists the public calendars.
* Deprecation notices are avoided at every logon with PHP 8.1 and newer, and
  from sabre/dav with PHP 8.4 and 8.5 (sabre/dav is updated to 4.7)

grommunio-dav 1.9 (2026-10-10)
==============================

Behavioral changes:

* The sync state is kept in the hidden folder GD-SyncState of each user's
  store instead of the SQLite database. Clients sync each collection once
  more after the update. SYNC_DB is only used for the GAL cache now.

Fixes:

* Hide private elements and tasks for others except delegates. Non-delegates
  only see schedule info (no details)
* Evaluate PidLidPrivate for private appointments (not only PR_SENSITIVITY)
* PUT/DELETE without permission answered 201/204 while nothing was stored;
  MAPI errors are now reported (403), unconvertible data with 415
* A failing table restriction made lookups return an arbitrary object
* calendar-query applied only component type and time range; all filters
  (text match, UID, task/note time ranges etc.) are now evaluated
* Truncated sync reports were not marked, clients missed remaining changes
* No sync token was issued for empty collections, and unchanged collections
  did not offer their token
* The GAL cache issued a new sync token on every refresh, making clients
  download the whole GAL again
* Collections renamed by clients changed their URL; the URL is now kept
* Folders with "/" or duplicate names were unreachable
* Stores/folders that cannot be opened failed with status 500 instead of
  404/403
* Opening a shared store replaced the logged on user
* Failed deletions of collections were reported as success
* Unknown users were listed as principals
* SABRE_AUTH_BACKEND "apache" failed every request with status 500; it is now
  refused with 501 and a log message
* Names of deleted objects in sync reports are encoded
* Time zone observances are trimmed per VTIMEZONE

Enhancements:

* Calendars without write permissions are now properly offered read-only to
  clients
* Calendars without at least read permissions are not listed / made visible
* Support for distribution lists (contact groups)
* Stable UID for contacts without vCard UID
* Notes are offered as VJOURNAL calendars (Evolution memos, DAVx5 jtx Board)
* MAPI error names are logged alongside numeric codes
* Updated dependencies

grommunio-dav 1.8 (2026-09-24)
==============================

Fixes:

* Hierarchy of another user without foldervisible permission on the top of
  the information store returned no folders
* Warning for stores without PR_EC_ENABLED_FEATURES_L

Enhancements:

* User impersonation (ALLOW_IMPERSONATE)
* Calendar restriction built by getCalendarRestriction() from mapi-header-php,
  which is now required in version 2.3
* Modern constructor and member initialization

grommunio-dav 1.7 (2026-07-27)
==============================

Fixes:

* Stalled sync of some Apple devices
* Calendar metadata (color/order/displayname) from MKCALENDAR not applied
* Empty goid values resulted in wrong objects on lookup

Enhancements:

* Use primary_email from nsp_getuserinfo in principals
* Add logger to the PrincipalsBackend
* Read-only GAL
* Add named property constants for DAV folder metadata
* Add folder-level property read/write helpers
* Return composite id from CreateFolder
* Expose schedule-calendar-transp per calendar folder
* Addressbook-description on folder PROPFIND
* Implement updateCalendar to persist PROPPATCH mutations
* Rename address books and edit their description
* Improve handling for mismatching UID and objectUri
* Support open-ended time-range in calendar-query
* Improve goid resolving

grommunio-dav 1.6 (2025-12-16)
==============================

Fixes:

* Login with altnames
* New appointment as unread in grommunio-web and outlook

Enhancements:

* Task support
* Sabre's Apache authentication backend
* Let client know of server-side sync-token changes
* Log IP address for failed logins

Behavioral changes:

* move phpcs config file to recommended default


grommunio-dav 1.5 (2025-04-06)
==============================

Fixes:

* Urlencode vcaluids in anticipation of special characters

Behavioral changes:

* nginx: extend default fastcgi_read_timeout to 360s
* nginx: do not intercept DAV errors transported back to clients
* curb excessive calendar logging


grommunio-dav 1.4 (2025-01-28)
==============================

Fixes:

* Set default properties like last modification time for cross-device compatibility

Enhancements:

* Allow custom configuration snippets for nginx config templates
* Improvements on PHP 8.2+ support
* Optimizations on CardDAV setData calls
* Switch to Monolog facility

Behavioral changes:

* Respect the USER_PRIVILEGE_DAV flag of the user account on login
