# B3: the lock is taken for every instance, not only for one with a limit.
s#if \(\(int\) \$instance->customint3 > 0\) \{\n            \$written = \$this->enrol_holding_welcome_message\(#if (true) {\n            \$written = \$this->enrol_holding_welcome_message(# or die "b3: pattern did not match\n";
