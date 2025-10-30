<?php
if(!isset($_SESSION)) {
    session_start();
}

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MDT - Bureau du Shérif</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #374151;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 16px;
            border-radius: 8px;
            background-color: rgba(17, 24, 39, 0.95);
            border-left: 4px solid #3b82f6;
            color: #fff;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            transform: translateX(calc(100% + 40px));
            transition: transform 0.3s ease-out;
            z-index: 50;
            max-width: 350px;
        }
        
        .notification.show {
            transform: translateX(0);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background-color: #4b5563;
            padding: 0.75rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.875rem;
            color: #f3f4f6;
        }
        
        td {
            padding: 0.75rem;
            border-bottom: 1px solid #4b5563;
        }
        
        tr:hover {
            background-color: #4b5563;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white"> 