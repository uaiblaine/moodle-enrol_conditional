# T7: the reads under both locks may come from a replica.
s#\$DB->mark_tables_for_primary\('user_enrolments'\);##g == 2 or die "t7: pattern did not match\n";
