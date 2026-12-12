# Explain the reviewer grade

Moodle measures agreement between scores. Read the original comment as well to judge how useful the advice is.

## Compare the five levels

In **Simulator**, choose a submission and reviewer. The table separates the automatic assessment grade, the value included in the mean and the final reviewer mean. Choose a level to see the criterion breakdown.

| Comparison | Diogo out of 20 |
| --- | ---: |
| Very lax | 14.83 |
| Lax | 13.36 |
| Fair | 10.70 |
| Strict | 4.50 |
| Very strict | 0.00 |

These numbers belong to Ana’s example. The simulator recalculates forecasts from the assessments available in your activity. **Current** marks the last saved level. The site default appears before the first calculation.

## Read the deductions

Comparison with the best assessment normalises scores, calculates a weighted average assessment and selects the nearest reviews as references. With a tie it uses the closest reference for each review.

At **Fair**, Bruno is Diogo’s reference. Evidence costs 0.30 and Clarity costs 9.00. The assessment grade is **20 − 0.30 − 9.00 = 10.70**.

Open **How are deductions calculated?** to see the formula. Stricter comparisons, greater criterion weights and larger differences increase deductions. A difference matters more when scores vary little. The lowest possible grade is zero.

## Try an override

| Action | Effect |
| --- | --- |
| Moderate a contribution or override a submission | Preserves reviewer grades. |
| Override one assessment grade | The manual mark replaces the automatic one in the reviewer mean. |
| Change a weight | Can affect the submission, reference reviews and other reviewers’ grades. |
| Remove all overrides | Shows original assessments with current weights. |

Each simulation starts from saved values. Simulations never change grades, weights or the gradebook. A zero-weight assessment can still receive a grade. If all weights are zero, there is no reference and no automatic grade.

## Check the final mean

Every graded review counts once, including self-assessment. A 10.70 and a 20 average to 15.35. Override the first with 14 and the average becomes 17. Zero counts. A dash means no grade.

Overrides applied in the course gradebook outside Workshop are excluded. The report hides the mean when permissions or group restrictions prevent seeing all reviews.
