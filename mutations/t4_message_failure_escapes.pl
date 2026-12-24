# T4: a message that cannot be sent reports the written enrolment as failed.
s#debugging\('The welcome message could not be sent: ' \. \$e->getMessage\(\), DEBUG_DEVELOPER\);#throw \$e;# or die "t4: pattern did not match\n";
