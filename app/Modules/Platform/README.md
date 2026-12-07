# Platform module

Owner: Team A

Holds: Notifications, messaging, billing, governance, audit, admin, impact.

Folders: `Models`, `Actions`, `Http/Controllers`, `Policies`, `Database/Migrations`, `routes.php`.
Other modules call this one through its Actions and events, never through its tables.
