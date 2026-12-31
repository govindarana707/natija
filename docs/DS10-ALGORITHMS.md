# DS10 algorithm specification

## 1. Merit ranking with Merge Sort

`MeritRanking::mergeSort` splits the key list at its midpoint, sorts both halves recursively and merges by taking the left item on equality. `rank` returns the input rows with signatures and nullable ranks. The class processor supplies exact totals and stable student codes. The calculation descriptor orders subjects by ID and includes their codes, component limits, pass marks, credits, grading bands and versioned calculation policy.

```text
for each result:
    set rank to null
    hash the canonical descriptor using SHA-256
    reject two distinct descriptors with the same signature
    group passing row keys by signature
for each group:
    split recursively until each list contains at most one key
    merge by descending obtained/maximum, then descending weighted/credits
    use ascending student code for deterministic display of equal scores
    for each position starting at 1:
        when either academic ratio changes, set rank to position
        otherwise reuse the preceding rank
```

Cross-products compare exact ratios with BCMath. Display rounding and student code never break academic ties. For equal maxima, scores 90, 90 and 85 with equal GPAs produce 1, 1 and 3. NG rows have no rank. Different signatures start independent competitions. For n comparable students the sort takes O(n log n) time, O(n) auxiliary space and O(log n) stack depth at bounded numeric precision. Cohort preparation also reads and canonicalizes each student’s subject descriptors. There is no cross-class merit order.

## 2. Result processing and weighted GPA

`VerifiedClassSource` requires the current confirmed roster and one verified mark per included participant per compulsory subject. The processing service checks revisions, configuration and processing request, then hashes the canonical source manifest. Class generation, participant output and audit commit atomically. Verification and publication recheck the evidence. The class progresses from Pending to Processed, Verified and Published. Withdrawal ends public access. Controlled corrections before publication invalidate affected output and require fresh submission and review.

```text
for each participant and subject:
    validate configured components and convert decimal scores to integer hundredths
    reject an absent component with a numeric value or a score outside its limits
    distinguish an unentered required mark from zero and explicit absence
    add zero for absence and include the configured maximum
    compare 100 × obtained / maximum to each band by cross multiplication
    assign NG for absence, any component below pass, or the NG band
    accumulate obtained, maximum, credits and grade point × credit
reject the class if any result is incomplete or invalid
compute percentage = 100 × sum(obtained) / sum(maximum)
if any NG, suppress GPA and rank
otherwise compute GPA = sum(grade point × credit) / sum(credit)
rank, seal the versioned documents and store each participant once
```

`GradingRegistry` pins D06-A04-v1. Intervals include the lower bound and exclude the upper bound except for 100. Lower percentage limits are 0, 35, 40, 50, 60, 70, 80 and 90. The corresponding grades are NG, D, C, C+, B, B+, A and A+ with points unavailable, 1.60, 2.00, 2.40, 2.80, 3.20, 3.60 and 4.00.

For example, 90/100 at three credits and 70/100 at two credits, with components passed, give 80.00% and (4.00 × 3 + 3.20 × 2) / 5 = 3.68. `ExactArithmetic` uses integer quotient and remainder for half-up display at two places. Computation costs O(n s) for n students, s subjects and eight fixed bands, plus O(n s log s) for descriptor ordering and the cohort sorts. Processing retains class evidence in memory. BCMath and the pinned configuration are required. The grading registry is an academic policy without external certification.

## 3. Indexed HMAC-SHA256 result lookup

`LookupIndex` and `PublicResultAccess` implement this request path.

```text
validate and normalize exam code, symbol and ISO date of birth
resolve the stable exam ID and check public availability
select the one active secret and version
frame domain, version, string exam ID, symbol and date as an ordered JSON array
compute the binary HMAC-SHA256 using the independent version key
probe student_results by (lookup_version, lookup_digest)
require one valid published identity and recheck the sealed participant and revision
replace the session grant with a random token and its digest, result, revision, epoch and expiry
before HTML or PDF delivery recheck the session, publication, identity, token and expiry
```

The unique composite index rejects duplicate entries for the same version. Recheck the candidate with a constant-time digest comparison and live identity. Invalid, missing or withdrawn records receive a generic failure. The session carries one grant for 15 minutes. Withdrawal increments the class epoch, removes lookup entries and revokes access. The maintenance switch gates key changes. A failed rekey leaves access paused.

One active version is searchable. Configuration accepts up to three keys for rotation. For input length L and R indexed rows, the single probe costs O(L + log R) with a B-tree plus the authorization, rendering and lock work. The HMAC is a keyed lookup value. The snapshot digest checks document integrity. Neither provides strong student authentication from knowledge of birth date and symbol. Rate limits and protected key custody remain necessary.

## Reproducible evidence

- `tests/Unit/ExactResultsTest.php` and `tests/Feature/ResultsTest.php` exercise grading, exact arithmetic, ordering, cohort separation and class processing.
- `tests/Feature/ResultVerificationTest.php` and `tests/Feature/ResultPublicationTest.php` exercise stale evidence, atomic review, withdrawal and publication restrictions.
- `tests/Unit/LookupIndexTest.php`, `tests/Feature/SecureResultLookupTest.php` and `tests/Feature/MarksheetPdfTest.php` cover framing, key handling, public access and sealed output. The database fixtures also check unique binary keys and session grant checks.
