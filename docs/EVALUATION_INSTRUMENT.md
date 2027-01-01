# Selected ISO evaluation instrument

The instrument `verifacex-iso25010-2023-selected-v1` follows the Evaluation and Research Instrument sections and Table 3.16 of `Revised-VeriFaceX_SRC-Comments-Updated.docx`. Those sections select ISO/IEC 25010:2023 and four characteristics. An earlier objective still uses the term usability. The form follows the later, explicit 2023 selection and uses Interaction Capability.

ISO/IEC 25010 defines a quality model. The statements in this application are researcher-developed operationalizations for VeriFaceX. Content review and pilot testing by the study's advisers or evaluators are still needed before describing the questionnaire as validated. User ratings alone do not establish technical security, resource-efficiency benchmarks, or ISO certification.

| Characteristic | Selected sub-characteristics | Item IDs |
| --- | --- | --- |
| Functional Suitability | Functional completeness, functional correctness, functional appropriateness | fs_completeness, fs_correctness, fs_appropriateness |
| Performance Efficiency | Time behaviour, resource utilization | pe_time, pe_resources |
| Interaction Capability | Learnability, operability, user error protection | ic_learnability, ic_operability, ic_error_protection |
| Security | Confidentiality, integrity, authenticity, accountability | se_confidentiality, se_integrity, se_authenticity, se_accountability |

Each statement uses agreement ratings from 1 through 5. `Not observed` is stored as null and excluded from averages. It is distinct from neutral. All items require a selection, with at least one numerical answer needed to submit. Questions concern the respondent's own authorized experience. Shared student and instructor wording supports comparison while allowing unobserved features to be excluded.

The results page calculates a characteristic mean from its observed item ratings across all revised responses. It shows the rating count. The overall score is the equally weighted mean of characteristics with observed ratings. A record-level summary uses the same characteristic weighting for that respondent. Missing observations and respondent coverage must be considered when interpreting results. The questionnaire is a selected-characteristic study instrument, rather than coverage of all nine characteristics of the 2023 product quality model.

The migration `2026_11_10_000001_add_versioned_evaluation_instrument` adds a nullable JSON response column and makes the eight historical score columns nullable. Existing rows retain their original scores. Revised submissions leave those legacy scores null and save instrument version, respondent role and exact item ratings in JSON. Completed evaluations suppress future prompts. Repeated revised submissions preserve the first record. Historical and revised-instrument summaries are separated. A rollback refuses to discard versioned responses.

Before the approved migration is applied, the application continues serving the earlier questionnaire. New-instrument requests return a controlled setup-pending response if the column is absent. Production migrations require explicit approval and are never part of container startup.

Sources

- ISO product quality model and edition information https://www.iso.org/standard/78176.html
- ISTQB Test Analyst syllabus Appendix B maps ISO/IEC 25010:2023 characteristics and sub-characteristics https://www.istqb.org/wp-content/uploads/sdm-uploads/ISTQB-CTAL-TA-Syllabus-v4.0-EN-4.pdf
- Study selection from the supplied manuscript's Evaluation section and Table 3.16. The original Word document is preserved.
