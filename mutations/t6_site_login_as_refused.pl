# T6: a session logged in as for the whole site is refused too, which core allows.
s#is_loggedinas\(\) && \$USER->loginascontext->contextlevel == CONTEXT_COURSE\)#is_loggedinas())# or die "t6: pattern did not match\n";
