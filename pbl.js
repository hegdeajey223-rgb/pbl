let currentEligibility = null;
let selectedApplicationScheme = "";

function showForm(gender) {
    document.getElementById("home").style.display = "none";
    document.getElementById("eligibility-form").style.display = "block";
    document.getElementById("application-panel").hidden = true;
    document.getElementById("result").replaceChildren();
    if (gender) {
        document.getElementById("gender").value = gender;
        document.getElementById("selectedScheme").textContent =
            gender === "Female" ? "Checking girls' scholarship eligibility" : "Checking boys' scholarship eligibility";
    } else {
        document.getElementById("selectedScheme").textContent = "Checking eligibility for all students";
    }
    updateGenderQuestions(gender);
    window.scrollTo({ top: 0, behavior: "smooth" });
}

function updateGenderQuestions(gender) {
    const pragatiQuestion = document.getElementById("pragatiQuestion");
    const pragatiInput = document.getElementById("pragatiFamilyLimit");
    const isMale = gender === "Male";

    pragatiQuestion.hidden = isMale;
    pragatiInput.required = !isMale;
    if (isMale) {
        pragatiInput.value = "no";
    }
}

async function checkEligibility(event) {
    event.preventDefault();

    const form = document.getElementById("eligibilityForm");
    if (!form.reportValidity()) {
        return;
    }

    const result = document.getElementById("result");
    result.textContent = "Checking your details...";
    document.getElementById("application-panel").hidden = true;

    try {
        const response = await fetch("eligibility.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: new URLSearchParams(new FormData(form))
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || "Unable to check eligibility.");
        }

        try {
            await fetch("save_details.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: new URLSearchParams(new FormData(form))
            });
        } catch (saveError) {
            console.error("Unable to save student details:", saveError);
        }

        currentEligibility = data.student;
        result.replaceChildren();

        const box = document.createElement("div");
        box.className = "result-box";

        const heading = document.createElement("h3");
        heading.textContent = `Hello ${data.student.name}!`;
        box.appendChild(heading);

        const note = document.createElement("p");
        note.textContent = "Preliminary matches only. The scheme authority makes the final eligibility decision.";
        box.appendChild(note);

        if (data.schemes.length === 0) {
            const message = document.createElement("p");
            message.textContent = "No matching schemes were found. Review your answers or check the scheme conditions.";
            box.appendChild(message);
        } else {
            const message = document.createElement("p");
            message.textContent = "You may start an application for these matching schemes in this portal:";
            box.appendChild(message);

            const list = document.createElement("ul");
            data.schemes.forEach((scheme) => {
                const item = document.createElement("li");
                const button = document.createElement("button");
                button.type = "button";
                button.className = "apply-button";
                button.textContent = `Apply: ${scheme}`;
                button.addEventListener("click", () => openApplication(scheme));
                item.appendChild(button);
                list.appendChild(item);
            });
            box.appendChild(list);
        }

        result.appendChild(box);
    } catch (error) {
        console.error(error);
        result.textContent = error.message || "Error connecting to the server.";
    }
}

function openApplication(scheme) {
    if (!currentEligibility) {
        return;
    }

    selectedApplicationScheme = scheme;
    document.getElementById("applicationScheme").value = scheme;
    document.getElementById("applicationSchemeName").textContent = scheme;
    document.getElementById("applicationStatus").textContent = "";
    document.getElementById("applicationForm").reset();
    document.getElementById("applicationScheme").value = scheme;

    const isScStScheme = scheme === "SC / ST Student Scholarship";
    const isSwanathScheme = scheme === "AICTE Swanath Scholarship";
    document.getElementById("casteCertificateField").hidden = !isScStScheme;
    document.getElementById("swanathProofField").hidden = !isSwanathScheme;
    document.getElementById("casteCertificateDocument").required = isScStScheme;
    document.getElementById("swanathProof").required = isSwanathScheme;
    document.getElementById("application-panel").hidden = false;
    document.getElementById("application-panel").scrollIntoView({ behavior: "smooth" });
}

async function submitApplication(event) {
    event.preventDefault();

    const form = document.getElementById("applicationForm");
    if (!form.reportValidity()) {
        return;
    }

    const applicationData = new FormData(form);
    for (const [key, value] of new FormData(document.getElementById("eligibilityForm"))) {
        applicationData.set(key, value);
    }
    applicationData.set("scheme", selectedApplicationScheme);

    const status = document.getElementById("applicationStatus");
    const submitButton = form.querySelector('button[type="submit"]');
    status.textContent = "Submitting your application...";
    submitButton.disabled = true;

    try {
        const response = await fetch("submit_application.php", {
            method: "POST",
            body: applicationData
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || "Unable to submit your application.");
        }

        status.textContent = `Application submitted successfully. Reference number: ${data.application_id}.`;
        form.reset();
    } catch (error) {
        console.error(error);
        status.textContent = error.message || "Error connecting to the server.";
    } finally {
        submitButton.disabled = false;
    }
}

function closeApplication() {
    document.getElementById("application-panel").hidden = true;
    document.getElementById("result").scrollIntoView({ behavior: "smooth" });
}

function goBack() {
    document.getElementById("eligibility-form").style.display = "none";
    document.getElementById("application-panel").hidden = true;
    document.getElementById("home").style.display = "block";
    document.getElementById("result").replaceChildren();
    document.getElementById("eligibilityForm").reset();
    document.getElementById("selectedScheme").textContent = "";
    currentEligibility = null;
    window.scrollTo({ top: 0, behavior: "smooth" });
}
