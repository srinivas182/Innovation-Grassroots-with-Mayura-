# Identity module

Owner: Team A

Holds: Users, roles, verification, consent, guardians.

Folders: `Models`, `Actions`, `Http/Controllers`, `Policies`, `Database/Migrations`, `routes.php`.
Other modules call this one through its Actions and events, never through its tables.
