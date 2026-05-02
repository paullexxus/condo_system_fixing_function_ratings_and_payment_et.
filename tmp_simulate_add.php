<?php
include 'c:/wamp64/www/BookIT/config/db.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

                $unit_name = "Test Unit";
                $host_id = 1;
                $branch_id = 17;
                $description = "Desc";
                $price_per_night = 1500.50; // EXPECTED NON-ZERO
                $price_per_month = 0.0;
                $pricing_type = "nightly";
                $capacity = 2;
                $street_address = "St";
                $unit_number = "T-1";
                $city = "City";
                $latitude = 14.5;
                $longitude = 121.0;
                $prop_type = "Condo";
                $bed_config = "1BR";
                $bed_details = "1 Bed";
                $bath_count = 1;
                $area = 30.0;
                $check_in = "14:00";
                $check_out = "12:00";
                $min_stay = 1;
                $max_stay = 30;
                $deposit = 0.0;
                $rules = "No";
                $utilities = "Wifi";
                $parking = "None";
                $booking_type = "instant";
                $visibility = "active";
                $max_capacity = 2;
                $extra_guests = 0;
                $extra_fee = 0.0;
                $updated_by_role = "host";
                $updated_by_id = 1;

                $sql = "INSERT INTO units (
                            unit_name, host_id, branch_id, description, 
                            price_per_night, price_per_month, pricing_type, max_occupancy, 
                            is_available, approval_status, street_address, unit_number, city, 
                            latitude, longitude, property_type, bed_config, bed_details, 
                            bathroom_count, floor_area, check_in_time, check_out_time, 
                            min_stay, max_stay, security_deposit, house_rules, utility_info, 
                            parking_info, booking_type, status_visibility, 
                            max_capacity, extra_guests_allowed, extra_guest_fee, 
                            updated_by_role, updated_by_id, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $conn->prepare($sql);
                if(!$stmt) die($conn->error);
                $stmt->bind_param("siisddsisssddsssddssiidsssssiidsi", 
                    $unit_name, $host_id, $branch_id, $description, 
                    $price_per_night, $price_per_month, $pricing_type, $capacity, 
                    $street_address, $unit_number, $city, 
                    $latitude, $longitude, $prop_type, $bed_config, $bed_details, 
                    $bath_count, $area, $check_in, $check_out, 
                    $min_stay, $max_stay, $deposit, $rules, $utilities, 
                    $parking, $booking_type, $visibility,
                    $max_capacity, $extra_guests, $extra_fee,
                    $updated_by_role, $updated_by_id
                );
                $res = $stmt->execute();
                echo "Insert Status: " . ($res ? 'Success' : 'Failed: ' . $stmt->error);
                $id = $conn->insert_id;
                
                $get = $conn->query("SELECT price_per_night FROM units WHERE unit_id = $id")->fetch_assoc();
                echo "<br>Stored Price: " . $get['price_per_night'];
                
                // Cleanup
                $conn->query("DELETE FROM units WHERE unit_id = $id");
