<?php
// archive_listing.php
session_start();
require 'mysql_connect.php';

if (!isset($_SESSION['owner_id'])) {
  header('Location: LoginModule.php');
  exit();
}

$owner_id  = (int)$_SESSION['owner_id'];
$listing_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($listing_id <= 0) {
  header('Location: DashboardUO.php?err=bad_request');
  exit();
}

// Make sure the listing belongs to the logged-in owner and is not deleted
$stmt = $conn->prepare("
  UPDATE tblistings
  SET is_archived = 1,
      is_visible = 0,
      is_available = 0,
      availability_status = 'unavailable'
  WHERE id = ?
    AND owner_id = ?
    AND is_deleted = 0
    AND is_archived = 0
");
$stmt->bind_param("ii", $listing_id, $owner_id);
$stmt->execute();

if ($stmt->affected_rows > 0) {
  $stmt->close();
  $conn->close();
  header('Location: DashboardUO.php#archivedListings');
  exit();
}

$stmt->close();
$conn->close();
header('Location: DashboardUO.php#listings-section');
exit();
