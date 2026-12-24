# T8: a stored tree that cannot be read refuses the form when it is sent back.
s#return \$instance && \$this->is_stored_tree\(\$json, \$instance\) \? null : \$e->getMessage\(\);#return \$e->getMessage();# or die "t8: pattern did not match\n";
