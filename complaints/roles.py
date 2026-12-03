"""Who can see what.

- Complaint handlers: complaints only
- Client service: enquiries only
- Trading desk: account applications only
- Administrators (and superusers): everything, including staff accounts
"""
from django.core.exceptions import PermissionDenied

from .models import Complaint

PERMISSION_FOR_TYPE = {
    Complaint.CaseType.COMPLAINT: "complaints.handle_complaints",
    Complaint.CaseType.ENQUIRY: "complaints.handle_enquiries",
    Complaint.CaseType.APPLICATION: "complaints.handle_applications",
}
CODENAME_FOR_TYPE = {
    Complaint.CaseType.COMPLAINT: "handle_complaints",
    Complaint.CaseType.ENQUIRY: "handle_enquiries",
    Complaint.CaseType.APPLICATION: "handle_applications",
}

ADMIN_GROUP = "Administrators"
COMPLAINTS_GROUP = "Complaint handlers"
CLIENT_SERVICE_GROUP = "Client service"
TRADING_GROUP = "Trading desk"

# Cases staff can log by hand in the portal (applications arrive with documents from the website).
LOGGABLE_TYPES = [Complaint.CaseType.COMPLAINT, Complaint.CaseType.ENQUIRY]


def can_access(user, case_type):
    return bool(user and user.is_authenticated and (user.is_superuser or user.has_perm(PERMISSION_FOR_TYPE[case_type])))


def allowed_types(user):
    return [t for t in Complaint.CaseType.values if can_access(user, t)]


def require(user, case_type):
    if not can_access(user, case_type):
        raise PermissionDenied


def is_admin(user):
    return bool(user and user.is_authenticated and (user.is_superuser or user.groups.filter(name=ADMIN_GROUP).exists()))


def loggable_types(user):
    return [t for t in allowed_types(user) if t in LOGGABLE_TYPES]


ROLE_NAMES = {
    Complaint.CaseType.COMPLAINT: "Complaints",
    Complaint.CaseType.ENQUIRY: "Client service",
    Complaint.CaseType.APPLICATION: "Trading desk",
}


def role_label(user):
    if user.is_superuser or is_admin(user):
        return "Administrator"
    types = allowed_types(user)
    if not types:
        return "No case access"
    if types == [Complaint.CaseType.COMPLAINT]:
        return "Complaint handler"
    return " & ".join(ROLE_NAMES[t] for t in types)
