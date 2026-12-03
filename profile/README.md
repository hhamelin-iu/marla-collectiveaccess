# MARLA installation profile

`marla_profile.xml` is the single source for MARLA's CollectiveAccess schema: locales,
lists and vocabularies, metadata elements, types, relationship types, editor screens,
displays, search forms, roles and groups. It contains no records, logins or donor data.

It is exported from the running system, so it always matches what is live:

    podman cp tools/export_profile.php marla-ca-web:/tmp/export_profile.php
    podman exec -u www-data marla-ca-web php /tmp/export_profile.php
    podman cp marla-ca-web:/tmp/marla_profile.xml profile/marla_profile.xml

(`caUtils export-profile` does the same, but in these containers it connects before reading the
database password from the environment and fails with "Access denied ... using password: NO".)

Re-export and commit after any schema change made in Providence (new field, list item,
editor screen) so a rebuild gets it too. Check the result validates:

    xmllint --noout --schema <providence>/install/profiles/xml/profile.xsd profile/marla_profile.xml

compose.yaml mounts it into the installer as `install/profiles/xml/marla_profile.xml`.
The older one-off schema scripts (tools/archive/upgrade_*.php) are history: their
results are already in this profile.
