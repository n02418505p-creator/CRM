from django.db import migrations, models


class Migration(migrations.Migration):
    dependencies = [
        ("complaints", "0008_fill_enquiry_details"),
    ]

    operations = [
        migrations.AlterModelOptions(
            name="complaint",
            options={
                "ordering": ["-date_received"],
                "permissions": [
                    ("handle_complaints", "Can work on complaints"),
                    ("handle_enquiries", "Can work on enquiries"),
                    ("handle_applications", "Can work on account applications"),
                ],
            },
        ),
        migrations.AlterField(
            model_name="complaint",
            name="case_type",
            field=models.CharField(
                choices=[("complaint", "Complaint"), ("enquiry", "Enquiry"), ("application", "Account application")],
                db_index=True,
                default="complaint",
                max_length=20,
                verbose_name="type",
            ),
        ),
        migrations.AlterField(
            model_name="complaint",
            name="nature_of_complaint",
            field=models.TextField(blank=True, verbose_name="nature of the complaint"),
        ),
        migrations.AddField(
            model_name="complaint",
            name="account_type",
            field=models.CharField(blank=True, max_length=60, verbose_name="account type"),
        ),
        migrations.AddField(
            model_name="complaint",
            name="exchange",
            field=models.CharField(blank=True, max_length=30),
        ),
        migrations.AddField(
            model_name="complaint",
            name="documents",
            field=models.JSONField(blank=True, default=list),
        ),
    ]
