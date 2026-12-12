# Review the file part of a native raw backup

Before a future held restore handles file bytes, independently verify the
committed capture receipt and authenticate the private encrypted envelope.
The trusted operator path can then give raw_restore_file_review.review
the exact decoded file-component bytes, the component digest from that
authenticated envelope, and the expected source customer and service from
the reviewed intent. The archive cannot choose its own authority.

The review checks the bounded source format, exact ownership fields, entry
count and depth, unambiguous paths, decoded sizes, and each file digest.
It returns only counts and a neutral fingerprint of the names, types,
sizes and file digests. The fingerprint can be compared with an
independently measured held destination later; it is not an authority
token and does not prove that destination exists or is equal. It does not
open files or return file bytes or paths.

An exact 8 MiB synthetic capture passes this component check. This does
not enlarge the source or serialized archive limits. It does not inspect
SQL, reserve a destination, restore files, declare recovery complete, or
authorize publication. No customer or admin route invokes this module.

Run the isolated component suite with:

    python3 -B tests/Integration/RawRestoreFileReviewTest.py
